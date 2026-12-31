<?php

// F8.1 QA uses a separately named MariaDB database. Never reset the working database.
use App\Features\BidAcceptance\BidAcceptanceService;
use App\Features\ProviderVerification\VerificationService;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;

require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$mode = $argv[1] ?? 'init';
$directory = storage_path('app/private/admin-management-qa');
if (! is_dir($directory)) {
    mkdir($directory, 0700, true);
}
if (DB::getDriverName() !== 'mysql') {
    throw new RuntimeException('MariaDB/MySQL is required.');
}
$working = DB::getDatabaseName();
$tables = ['users', 'provider_profiles', 'bookings', 'bidding_posts', 'bids', 'task_assignments', 'task_progress_updates', 'task_status_history'];
$columns = [];
foreach ($tables as $table) {
    $columns[$table] = Schema::getColumnListing($table);
}
$digests = function () use ($tables, &$columns): array {
    $result = [];
    foreach ($tables as $table) {
        $result[$table] = hash('sha256', json_encode(DB::table($table)->select($columns[$table])->orderBy('id')->get(), JSON_THROW_ON_ERROR));
    }

    return $result;
};
$contextPath = $directory.'/context.json';
if ($mode === 'backup-migrate') {
    $config = DB::connection()->getConfig();
    $dump = PHP_OS_FAMILY === 'Windows' ? 'C:/xampp/mysql/bin/mysqldump.exe' : 'mysqldump';
    $backup = $directory.'/before-f81-'.date('Ymd-His').'.sql';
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
    echo 'PASS: private database backup saved; additive F8.1 management migration applied; all eight existing data tables unchanged.'.PHP_EOL;
    exit;
}
if ($mode === 'init') {
    if (is_file($contextPath)) {
        throw new RuntimeException('QA context already exists; preserve it before a new run.');
    }
    $database = 'minimates_f81_qa_'.bin2hex(random_bytes(6));
    $context = ['database' => $database, 'working_database' => $working, 'working_digests' => $digests(), 'working_columns' => $columns];
    DB::statement('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
} else {
    $context = json_decode(file_get_contents($contextPath), true, flags: JSON_THROW_ON_ERROR);
    $database = $context['database'];
    $columns = $context['working_columns'] ?? $columns;
}
if (! preg_match('/^minimates_f81_qa_[a-f0-9]{12}$/D', $database) || $database === $working) {
    throw new RuntimeException('Refusing an unverified QA database.');
}
if (in_array($mode, ['verify', 'verify-working'], true) && $context['working_digests'] !== $digests()) {
    throw new RuntimeException('Working records changed since QA initialization.');
}
if ($mode === 'verify-working') {
    echo 'PASS: existing working database records are unchanged.'.PHP_EOL;
    exit;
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
        $user = User::factory()->create(['name' => ucfirst($role).' F8.1 QA', 'email' => $role.'@f8.example.test', 'account_type' => $role, 'password' => $password]);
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
} elseif ($mode === 'prepare-browser') {
    $customer = User::findOrFail($context['accounts']['customer']['id']);
    $post = $customer->biddingPosts()->create(['title' => 'F8.1 moderation visibility test', 'category' => 'plumbing', 'description' => 'Repair and inspect the bathroom plumbing.', 'location' => 'Dhaka', 'budget_min' => 500, 'budget_max' => 2000, 'preferred_date' => today()->addDays(3), 'bidding_deadline' => now()->addDay()]);
    $context['open_task'] = $post->id;
    file_put_contents($contextPath, json_encode($context, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
    echo 'Prepared an isolated open-task fixture.'.PHP_EOL;
} elseif ($mode === 'race-review') {
    $start = (float) ($argv[4] ?? 0);
    while (microtime(true) < $start) {
        usleep(1000);
    }
    try {
        app(VerificationService::class)->review(User::findOrFail($context['accounts']['admin']['id']), (int) $argv[2], $argv[3] === 'approve', ['expected_status' => 'pending', 'reason' => 'Concurrent review verification decision.']);
        echo 'applied';
    } catch (ValidationException $exception) {
        echo 'stale';
    }
} elseif ($mode === 'concurrency') {
    $provider = User::factory()->create(['account_type' => 'provider']);
    $verification = app(VerificationService::class)->submit($provider, 'Professional skill and training information for concurrency verification.', null);
    $start = microtime(true) + 1;
    $workers = [];
    foreach (['approve', 'reject'] as $action) {
        $worker = new Process([PHP_BINARY, __FILE__, 'race-review', (string) $verification->id, $action, (string) $start]);
        $worker->start();
        $workers[] = $worker;
    }
    $outcomes = [];
    foreach ($workers as $worker) {
        $worker->wait();
        if (! $worker->isSuccessful()) {
            throw new RuntimeException('Concurrent worker failed: '.$worker->getErrorOutput());
        }
        $outcomes[] = trim($worker->getOutput());
    }
    sort($outcomes);
    if ($outcomes !== ['applied', 'stale'] || DB::table('admin_audit_logs')->where('target_type', 'verification_request')->where('target_id', $verification->id)->count() !== 1) {
        throw new RuntimeException('Conflicting reviews were not serialized.');
    }
    echo 'PASS: simultaneous MariaDB approve/reject produced one decision and one audit event; conflicting worker received a stale-state error.'.PHP_EOL;
} elseif ($mode === 'verify') {
    $assignment = DB::table('task_assignments')->where('id', $context['assignment'])->first();
    if ($assignment->status !== 'completed' || ! $assignment->completed_at || DB::table('bookings')->count() !== 1
        || ! DB::table('provider_verification_requests')->where('provider_id', $context['accounts']['provider']['id'])->where('status', 'approved')->exists()
        || ! DB::table('reports')->where('status', 'resolved')->exists()
        || DB::table('users')->where('account_status', 'suspended')->exists()
        || ! DB::table('admin_audit_logs')->where('action', 'task_hidden')->exists()) {
        throw new RuntimeException('Browser workflow did not reach the expected state.');
    }
    echo 'PASS: real MariaDB booking/completion, verification, resolved report, suspension/reactivation, moderation and audit events; original working data unchanged.'.PHP_EOL;
} elseif ($mode === 'reset-qa-cache') {
    DB::table('cache')->delete();
    echo 'Cleared only the isolated QA cache.'.PHP_EOL;
} elseif ($mode === 'serve') {
    foreach (['DB_DATABASE' => $database, 'DB_URL' => '', 'APP_URL' => 'http://127.0.0.1:8099', 'SESSION_DRIVER' => 'file', 'CACHE_STORE' => 'database'] as $key => $value) {
        putenv($key.'='.$value);
        $_ENV[$key] = $_SERVER[$key] = $value;
    }
    config(['app.url' => 'http://127.0.0.1:8099', 'session.driver' => 'file', 'cache.default' => 'database']);
    Artisan::call('serve', ['--host' => '127.0.0.1', '--port' => 8099, '--no-reload' => true]);
} else {
    throw new InvalidArgumentException('Use init, prepare-browser, serve, verify, verify-working, concurrency, reset-qa-cache or backup-migrate.');
}
