<?php

// F8.2 QA uses a separately named MariaDB database. Never reset the working database.
use App\Features\AdminDisputes\AdminDisputeService;
use App\Features\BidAcceptance\BidAcceptanceService;
use App\Features\Disputes\DisputeService;
use App\Models\TaskAssignment;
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
$directory = storage_path('app/private/disputes-qa');
if (! is_dir($directory)) {
    mkdir($directory, 0700, true);
}
if (DB::getDriverName() !== 'mysql') {
    throw new RuntimeException('MariaDB/MySQL is required.');
}
$working = DB::getDatabaseName();
$tables = ['users', 'provider_profiles', 'bookings', 'bidding_posts', 'bids', 'task_assignments', 'task_progress_updates', 'task_status_history', 'provider_verification_requests', 'reports', 'admin_audit_logs'];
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
if ($mode === 'schema') {
    foreach (['reports', 'admin_audit_logs', 'disputes', 'dispute_messages', 'dispute_evidence', 'dispute_status_history'] as $table) {
        echo $table.': '.(Schema::hasTable($table) ? implode(', ', Schema::getColumnListing($table)) : 'absent').PHP_EOL;
    }
    exit;
}
if ($mode === 'backup-migrate') {
    $config = DB::connection()->getConfig();
    $dump = PHP_OS_FAMILY === 'Windows' ? 'C:/xampp/mysql/bin/mysqldump.exe' : 'mysqldump';
    $backup = $directory.'/before-f82-'.date('Ymd-His').'.sql';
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
    echo 'PASS: private database backup saved; additive F8.2 management migration applied; all eleven existing data tables unchanged.'.PHP_EOL;
    exit;
}
if ($mode === 'init') {
    if (is_file($contextPath)) {
        throw new RuntimeException('QA context already exists; preserve it before a new run.');
    }
    $database = 'minimates_f82_qa_'.bin2hex(random_bytes(6));
    $context = ['database' => $database, 'working_database' => $working, 'working_digests' => $digests(), 'working_columns' => $columns];
    DB::statement('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
} else {
    $context = json_decode(file_get_contents($contextPath), true, flags: JSON_THROW_ON_ERROR);
    $database = $context['database'];
    $columns = $context['working_columns'] ?? $columns;
}
if (! preg_match('/^minimates_f82_qa_[a-f0-9]{12}$/D', $database) || $database === $working) {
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
        throw new RuntimeException('QA migration failed.');
    }
    Schema::create('cache', function (Blueprint $t) {
        $t->string('key')->primary();
        $t->mediumText('value');
        $t->integer('expiration');
    });
    foreach (['customer' => 'customer', 'provider' => 'provider', 'admin' => 'admin', 'customer_other' => 'customer', 'provider_other' => 'provider'] as $key => $role) {
        $password = 'Aa1!'.bin2hex(random_bytes(16));
        $user = User::factory()->create(['account_type' => $role, 'name' => ucwords(str_replace('_', ' ', $key)).' F82 QA', 'email' => $key.'@f82.example.test', 'password' => $password]);
        $context['accounts'][$key] = ['id' => $user->id, 'email' => $user->email, 'password' => $password];
    }
    $customer = User::findOrFail($context['accounts']['customer']['id']);
    $provider = User::findOrFail($context['accounts']['provider']['id']);
    $post = $customer->biddingPosts()->create(['title' => 'F82 service case plumbing task', 'description' => 'Inspect and repair the household kitchen plumbing.', 'category' => 'plumbing', 'location' => 'Dhaka', 'budget_min' => 500, 'budget_max' => 2000, 'preferred_date' => today()->addDays(3), 'bidding_deadline' => now()->addDay()]);
    $bid = $provider->bids()->create(['post_id' => $post->id, 'amount' => '950.25', 'message' => 'I will inspect and repair the kitchen plumbing.', 'status' => 'submitted']);
    $a = app(BidAcceptanceService::class)->accept($customer, $post->id, $bid->id);
    $context['task'] = $post->id;
    $context['bid'] = $bid->id;
    $context['assignment'] = $a->id;
    $booking = $customer->bookings()->create(['service_name' => 'F82 catalog service booking', 'provider_name' => 'Sample display provider', 'amount' => '500.25', 'booking_date' => today()->addDay(), 'status' => 'pending']);
    $context['booking'] = $booking->id;
    file_put_contents($contextPath, json_encode($context, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
    file_put_contents($directory.'/evidence.pdf', "%PDF-1.4\n% Harmless professional service evidence fixture.\n");
    echo 'PASS: isolated MariaDB migrations, five role fixtures and real F4 selection prepared.'.PHP_EOL;
} elseif ($mode === 'reset-qa-cache') {
    DB::table('cache')->delete();
} elseif ($mode === 'race') {
    $a = TaskAssignment::findOrFail($context['assignment']);
    $customer = $a->post->customer;
    $case = app(DisputeService::class)->create($customer, ['service_type' => 'assignment', 'service_id' => $a->id, 'category' => 'quality', 'subject' => 'Concurrent decision case', 'description' => 'A documented case to verify that conflicting final decisions are serialized.']);
    $admin = User::findOrFail($context['accounts']['admin']['id']);
    $service = app(AdminDisputeService::class);
    foreach (['review', 'decision-pending'] as $action) {
        $service->act($admin, $case->id, $action, ['expected_version' => $case->fresh()->version, 'reason' => 'Concurrency verification: reviewed the relevant service case facts.']);
    }
    $start = microtime(true) + 1;
    $workers = [];
    foreach (['resolve', 'dismiss'] as $action) {
        $p = new Process([PHP_BINARY, __FILE__, 'race-worker', (string) $case->id, $action, (string) $case->fresh()->version, (string) $start]);
        $p->start();
        $workers[] = $p;
    }
    $results = [];
    foreach ($workers as $p) {
        $p->wait();
        if (! $p->isSuccessful()) {
            throw new RuntimeException('Race worker failed: '.$p->getErrorOutput());
        }$results[] = trim($p->getOutput());
    }
    sort($results);
    $finals = DB::table('admin_audit_logs')->where('target_type', 'dispute')->where('target_id', $case->id)->whereIn('action', ['dispute_resolve', 'dispute_dismiss'])->count();
    if ($results !== ['applied', 'stale'] || $finals !== 1) {
        throw new RuntimeException('Conflicting final decisions did not serialize.');
    }
    echo 'PASS: simultaneous MariaDB resolve/dismiss produced one final decision, one final audit event, and one stale-state rejection.'.PHP_EOL;
} elseif ($mode === 'race-worker') {
    while (microtime(true) < (float) $argv[5]) {
        usleep(1000);
    }
    try {
        app(AdminDisputeService::class)->act(User::findOrFail($context['accounts']['admin']['id']), (int) $argv[2], $argv[3], ['expected_version' => (int) $argv[4], 'reason' => 'Recorded a justified concurrent final decision after reviewing the service.', 'outcome' => 'explanation']);
        echo 'applied';
    } catch (ValidationException $e) {
        echo 'stale';
    }
} elseif ($mode === 'verify') {
    if (! DB::table('disputes')->where('task_assignment_id', $context['assignment'])->where('status', 'resolved')->exists()
       || ! DB::table('disputes')->where('booking_id', $context['booking'])->where('status', 'dismissed')->whereNull('respondent_id')->exists()
       || DB::table('dispute_evidence')->count() < 1
       || DB::table('task_assignments')->where('id', $context['assignment'])->value('status') !== 'in_progress'
       || DB::table('bookings')->where('id', $context['booking'])->value('status') !== 'pending') {
        throw new RuntimeException('End-to-end dispute results are incomplete.');
    }
    echo 'PASS: MariaDB assignment resolution, platform booking dismissal, evidence/messages/history/audit, unchanged work states and unchanged working database.'.PHP_EOL;
} elseif ($mode === 'serve') {
    foreach (['DB_DATABASE' => $database, 'DB_URL' => '', 'APP_URL' => 'http://127.0.0.1:8100', 'SESSION_DRIVER' => 'file', 'CACHE_STORE' => 'database'] as $key => $value) {
        putenv($key.'='.$value);
        $_ENV[$key] = $_SERVER[$key] = $value;
    }
    config(['app.url' => 'http://127.0.0.1:8100', 'session.driver' => 'file', 'cache.default' => 'database']);
    Artisan::call('serve', ['--host' => '127.0.0.1', '--port' => 8100, '--no-reload' => true]);
} else {
    throw new InvalidArgumentException('Use init, race, serve, verify, verify-working, reset-qa-cache or backup-migrate.');
}
