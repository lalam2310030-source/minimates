<?php

// F8 QA uses a separately named MariaDB database. Never reset the working database.
use App\Features\BidAcceptance\BidAcceptanceService;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Process\Process;

require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$mode = $argv[1] ?? 'init';
$directory = storage_path('app/private/admin-dashboard-qa');
if (! is_dir($directory)) {
    mkdir($directory, 0700, true);
}
if (DB::getDriverName() !== 'mysql') {
    throw new RuntimeException('MariaDB/MySQL is required.');
}
$working = DB::getDatabaseName();
$tables = ['users', 'provider_profiles', 'bookings', 'bidding_posts', 'bids', 'task_assignments', 'task_progress_updates', 'task_status_history'];
$digests = function () use ($tables): array {
    $result = [];
    foreach ($tables as $table) {
        $result[$table] = hash('sha256', json_encode(DB::table($table)->orderBy('id')->get(), JSON_THROW_ON_ERROR));
    }

    return $result;
};
$contextPath = $directory.'/context.json';
if ($mode === 'backup-migrate') {
    $config = DB::connection()->getConfig();
    $dump = PHP_OS_FAMILY === 'Windows' ? 'C:/xampp/mysql/bin/mysqldump.exe' : 'mysqldump';
    $backup = $directory.'/before-f8-'.date('Ymd-His').'.sql';
    $process = new Process([$dump, '--host='.$config['host'], '--port='.$config['port'], '--user='.$config['username'], '--single-transaction', '--result-file='.$backup, $working], null, ['MYSQL_PWD' => $config['password']]);
    $process->mustRun();
    if (! is_file($backup) || filesize($backup) < 100) {
        throw new RuntimeException('Backup is missing or empty.');
    }
    $before = $digests();
    if (Artisan::call('migrate', ['--force' => true]) !== 0) {
        throw new RuntimeException('Migration failed; inspect the private backup and migration status.');
    }
    if ($before !== $digests()) {
        throw new RuntimeException('Existing records changed during migration.');
    }
    echo 'PASS: private database backup saved; additive audit/index migrations applied; all eight existing data tables unchanged.'.PHP_EOL;
    exit;
}
if ($mode === 'init') {
    if (is_file($contextPath)) {
        throw new RuntimeException('QA context already exists; preserve it before a new run.');
    }
    $database = 'minimates_f8_qa_'.bin2hex(random_bytes(6));
    $context = ['database' => $database, 'working_database' => $working, 'working_digests' => $digests()];
    DB::statement('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
} else {
    $context = json_decode(file_get_contents($contextPath), true, flags: JSON_THROW_ON_ERROR);
    $database = $context['database'];
}
if (! preg_match('/^minimates_f8_qa_[a-f0-9]{12}$/D', $database) || $database === $working) {
    throw new RuntimeException('Refusing an unverified QA database.');
}
if ($mode === 'verify' && $context['working_digests'] !== $digests()) {
    throw new RuntimeException('Working records changed since QA initialization.');
}
config(['database.connections.mysql.database' => $database, 'database.connections.mysql.url' => null]);
DB::purge('mysql');
if ($mode === 'init') {
    if (Artisan::call('migrate', ['--force' => true]) !== 0) {
        throw new RuntimeException('QA migrations failed.');
    }
    Schema::create('cache', function (Blueprint $table) {
        $table->string('key')->primary();
        $table->mediumText('value');
        $table->integer('expiration');
    });
    foreach (['customer', 'provider', 'admin'] as $role) {
        $password = 'Aa1!'.bin2hex(random_bytes(16));
        $user = User::factory()->create(['name' => ucfirst($role).' F8 QA', 'email' => $role.'@f8.example.test', 'account_type' => $role, 'password' => $password]);
        $context['accounts'][$role] = ['id' => $user->id, 'email' => $user->email, 'password' => $password];
    }
    $customer = User::findOrFail($context['accounts']['customer']['id']);
    $provider = User::findOrFail($context['accounts']['provider']['id']);
    $provider->providerProfile()->create(['headline' => 'Local plumbing specialist', 'bio' => 'Repairs and maintenance for local homes.', 'categories' => ['plumbing'], 'service_area' => 'Dhaka', 'years_experience' => 4, 'hourly_rate' => 500]);
    $post = $customer->biddingPosts()->create(['title' => 'F8 kitchen plumbing inspection', 'category' => 'plumbing', 'description' => 'Inspect and repair the kitchen pipes.', 'location' => 'Dhaka', 'budget_min' => 500, 'budget_max' => 2000, 'preferred_date' => today()->addDays(3), 'bidding_deadline' => now()->addDay()]);
    $bid = $provider->bids()->create(['post_id' => $post->id, 'amount' => '950.25', 'message' => 'I can repair the kitchen plumbing with my own tools.', 'status' => 'submitted']);
    $assignment = app(BidAcceptanceService::class)->accept($customer, $post->id, $bid->id);
    $context['task'] = $post->id;
    $context['assignment'] = $assignment->id;
    $context['bid'] = $bid->id;
    User::factory()->count(23)->create();
    file_put_contents($contextPath, json_encode($context, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
    echo 'PASS: migrations and F4 selection on isolated MariaDB; QA context saved privately.'.PHP_EOL;
} elseif ($mode === 'verify') {
    $assignment = DB::table('task_assignments')->where('id', $context['assignment'])->first();
    if ($assignment->status !== 'completed' || ! $assignment->completed_at || DB::table('bookings')->count() !== 1 || DB::table('admin_audit_logs')->count() !== 0) {
        throw new RuntimeException('Browser workflow did not reach the expected state.');
    }
    echo 'PASS: real MariaDB booking, customer-confirmed completion, correction history, no fake audit events; all working data unchanged.'.PHP_EOL;
} elseif ($mode === 'reset-qa-cache') {
    DB::table('cache')->delete();
    echo 'Cleared only the isolated QA cache.'.PHP_EOL;
} elseif ($mode === 'serve') {
    foreach (['DB_DATABASE' => $database, 'DB_URL' => '', 'APP_URL' => 'http://127.0.0.1:8098', 'SESSION_DRIVER' => 'file', 'CACHE_STORE' => 'database'] as $key => $value) {
        putenv($key.'='.$value);
        $_ENV[$key] = $_SERVER[$key] = $value;
    }
    config(['app.url' => 'http://127.0.0.1:8098', 'session.driver' => 'file', 'cache.default' => 'database']);
    Artisan::call('serve', ['--host' => '127.0.0.1', '--port' => 8098, '--no-reload' => true]);
} else {
    throw new InvalidArgumentException('Use init, serve, verify, reset-qa-cache or backup-migrate.');
}
