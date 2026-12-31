<?php

// F8.3 QA uses a separately named MariaDB database. Never reset the working database.
use App\Features\AdminPayouts\PayoutService;
use App\Features\BidAcceptance\BidAcceptanceService;
use App\Features\Payments\PaymentService;
use App\Features\Refunds\RefundService;
use App\Features\TaskAssignment\TaskAssignmentService;
use App\Features\TaskProgress\TaskProgressService;
use App\Models\Payment;
use App\Models\ProviderPayout;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;

require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$mode = $argv[1] ?? 'init';
$directory = storage_path('app/private/payments-qa');
if (! is_dir($directory)) {
    mkdir($directory, 0700, true);
}
if (DB::getDriverName() !== 'mysql') {
    throw new RuntimeException('MariaDB/MySQL is required.');
}
$working = DB::getDatabaseName();
$tables = ['users', 'provider_profiles', 'bookings', 'bidding_posts', 'bids', 'task_assignments', 'task_progress_updates', 'task_status_history', 'provider_verification_requests', 'reports', 'admin_audit_logs', 'disputes', 'dispute_messages', 'dispute_evidence', 'dispute_status_history'];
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
    foreach (['payments', 'payment_transactions', 'refund_requests', 'refund_transactions', 'provider_payouts', 'financial_ledger_entries'] as $table) {
        echo $table.': '.(Schema::hasTable($table) ? implode(', ', Schema::getColumnListing($table)) : 'absent').PHP_EOL;
    }
    exit;
}
if ($mode === 'backup-migrate') {
    $config = DB::connection()->getConfig();
    $dump = PHP_OS_FAMILY === 'Windows' ? 'C:/xampp/mysql/bin/mysqldump.exe' : 'mysqldump';
    $backup = $directory.'/before-f83-'.date('Ymd-His').'.sql';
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
    echo 'PASS: private database backup saved; additive F8.3 management migration applied; all fifteen existing data tables unchanged.'.PHP_EOL;
    exit;
}
if ($mode === 'init') {
    if (is_file($contextPath)) {
        throw new RuntimeException('QA context already exists; preserve it before a new run.');
    }
    $database = 'minimates_f83_qa_'.bin2hex(random_bytes(6));
    $context = ['database' => $database, 'working_database' => $working, 'working_digests' => $digests(), 'working_columns' => $columns];
    DB::statement('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
} else {
    $context = json_decode(file_get_contents($contextPath), true, flags: JSON_THROW_ON_ERROR);
    $database = $context['database'];
    $columns = $context['working_columns'] ?? $columns;
}
if (! preg_match('/^minimates_f83_qa_[a-f0-9]{12}$/D', $database) || $database === $working) {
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
        $user = User::factory()->create(['account_type' => $role, 'name' => ucwords(str_replace('_', ' ', $key)).' F83 QA', 'email' => $key.'@f83.example.test', 'password' => $password]);
        $context['accounts'][$key] = ['id' => $user->id, 'email' => $user->email, 'password' => $password];
    }
    $customer = User::findOrFail($context['accounts']['customer']['id']);
    $provider = User::findOrFail($context['accounts']['provider']['id']);
    $makeAssignment = function (string $title) use ($customer, $provider) {
        $post = $customer->biddingPosts()->create(['title' => $title, 'category' => 'plumbing', 'description' => 'Inspect and repair the household plumbing.', 'location' => 'Dhaka', 'budget_min' => 500, 'budget_max' => 2000, 'preferred_date' => today()->addDays(3), 'bidding_deadline' => now()->addDay()]);
        $bid = $provider->bids()->create(['post_id' => $post->id, 'amount' => '950.25', 'message' => 'I can inspect and repair the kitchen plumbing.', 'status' => 'submitted']);

        return app(BidAcceptanceService::class)->accept($customer, $post->id, $bid->id);
    };
    $a = $makeAssignment('F83 browser payment service');
    $context['assignment'] = $a->id;
    $race = $makeAssignment('F83 concurrency payment service');
    app(TaskAssignmentService::class)->acknowledge($provider, $race->id);
    $progress = app(TaskProgressService::class);
    $progress->perform($provider, $race->id, 'start', 0);
    $progress->perform($provider, $race->id, 'submitCompletion', 1, 'All repair work is complete and ready for customer confirmation.');
    $progress->perform($customer, $race->id, 'confirmCompletion', 2);
    $payment = app(PaymentService::class)->initiate($customer, $race->id);
    $context['race_payment'] = $payment->id;
    $booking = $customer->bookings()->create(['service_name' => 'F83 unconfirmed catalog request', 'provider_name' => 'Display provider', 'amount' => '500.25', 'booking_date' => today()->addDay(), 'status' => 'pending']);
    $context['booking'] = $booking->id;
    file_put_contents($contextPath, json_encode($context, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
    echo 'PASS: isolated MariaDB finance migration, five accounts and real service fixtures prepared.'.PHP_EOL;
} elseif ($mode === 'reset-qa-cache') {
    DB::table('cache')->delete();
} elseif ($mode === 'race-worker') {
    while (microtime(true) < (float) $argv[5]) {
        usleep(1000);
    }
    try {
        $kind = $argv[2];
        $id = (int) $argv[3];
        $key = $argv[4];
        $admin = User::findOrFail($context['accounts']['admin']['id']);
        if ($kind === 'charge') {
            app(PaymentService::class)->attempt(User::findOrFail($context['accounts']['customer']['id']), $id, $key, true);
        } elseif ($kind === 'refund-request') {
            app(RefundService::class)->request(User::findOrFail($context['accounts']['customer']['id']), $id, ['requested_amount' => '100.25', 'reason' => 'Concurrent refund request versus simulated settlement.']);
        } elseif ($kind === 'refund') {
            app(RefundService::class)->decide($admin, $id, 'process', ['expected_status' => 'approved', 'reason' => 'Concurrent simulated refund execution verification.']);
        } else {
            app(PayoutService::class)->process($admin, $id, ['expected_status' => 'pending', 'reason' => 'Concurrent simulation payout settlement verification.']);
        }
        echo 'applied';
    } catch (ValidationException $e) {
        echo 'blocked';
    }
} elseif ($mode === 'race') {
    $run = function (array $jobs) {
        $workers = [];
        $start = microtime(true) + 1;
        foreach ($jobs as [$kind,$id,$key]) {
            $p = new Process([PHP_BINARY, __FILE__, 'race-worker', $kind, (string) $id, $key, (string) $start]);
            $p->start();
            $workers[] = $p;
        } $results = [];
        foreach ($workers as $p) {
            $p->wait();
            if (! $p->isSuccessful()) {
                throw new RuntimeException('Financial worker failed: '.$p->getErrorOutput());
            }$results[] = trim($p->getOutput());
        }sort($results);
        if ($results !== ['applied', 'blocked']) {
            throw new RuntimeException('Competing operations did not serialize: '.json_encode($results));
        }
    };
    $id = $context['race_payment'];
    $key = (string) Str::uuid();
    $run([['charge', $id, $key], ['charge', $id, (string) Str::uuid()]]);
    if (DB::table('payment_transactions')->where('payment_id', $id)->where('outcome', 'succeeded')->count() !== 1) {
        throw new RuntimeException('Duplicate successful payment.');
    }
    $customer = User::findOrFail($context['accounts']['customer']['id']);
    $admin = User::findOrFail($context['accounts']['admin']['id']);
    $service = app(RefundService::class);
    $refund = $service->request($customer, $id, ['requested_amount' => '100.25', 'reason' => 'Concurrent refund and payout accounting verification.']);
    foreach (['review' => 'submitted', 'approve' => 'under_review'] as $action => $status) {
        $service->decide($admin, $refund->id, $action, ['expected_status' => $status, 'reason' => 'Reviewed the simulated refund for concurrency checks.']);
    }
    $payout = ProviderPayout::where('payment_id', $id)->firstOrFail();
    $run([['refund', $refund->id, ''], ['refund', $refund->id, '']]);
    // A processed refund changes the net obligation; simultaneous payouts must still execute once.
    $run([['payout', $payout->id, ''], ['payout', $payout->id, '']]);
    $payment = Payment::findOrFail($id);
    if ($payment->refunded_amount !== '100.25' || $payout->fresh()->payout_amount !== '850.00' || $payout->fresh()->status !== 'processed' || DB::table('financial_ledger_entries')->where('payment_id', $id)->count() !== 6) {
        throw new RuntimeException('Simulation balance invariant failed.');
    }
    echo 'PASS: simultaneous MariaDB charges, duplicate refund execution and duplicate payouts each applied once; exact refunded/net amounts and six balanced journal legs retained.'.PHP_EOL;
} elseif ($mode === 'exposure-race') {
    $customer = User::findOrFail($context['accounts']['customer']['id']);
    $provider = User::findOrFail($context['accounts']['provider']['id']);
    $post = $customer->biddingPosts()->create(['title' => 'F83 refund settlement race', 'category' => 'plumbing', 'description' => 'Inspect and repair the kitchen plumbing.', 'location' => 'Dhaka', 'budget_min' => 500, 'budget_max' => 2000, 'preferred_date' => today()->addDays(3), 'bidding_deadline' => now()->addDay()]);
    $bid = $provider->bids()->create(['post_id' => $post->id, 'amount' => '950.25', 'message' => 'I can complete these kitchen repairs.', 'status' => 'submitted']);
    $a = app(BidAcceptanceService::class)->accept($customer, $post->id, $bid->id);
    app(TaskAssignmentService::class)->acknowledge($provider, $a->id);
    $progress = app(TaskProgressService::class);
    $progress->perform($provider, $a->id, 'start', 0);
    $progress->perform($provider, $a->id, 'submitCompletion', 1, 'The service work is complete and ready for confirmation.');
    $progress->perform($customer, $a->id, 'confirmCompletion', 2);
    $service = app(PaymentService::class);
    $payment = $service->initiate($customer, $a->id);
    $service->attempt($customer, $payment->id, (string) Str::uuid(), true);
    $payout = $payment->payout;
    $start = microtime(true) + 1;
    $workers = [];
    foreach ([['refund-request', $payment->id], ['payout', $payout->id]] as [$kind,$id]) {
        $p = new Process([PHP_BINARY, __FILE__, 'race-worker', $kind, (string) $id, '', (string) $start]);
        $p->start();
        $workers[] = $p;
    }
    $results = [];
    foreach ($workers as $p) {
        $p->wait();
        if (! $p->isSuccessful()) {
            throw new RuntimeException('Settlement race worker failed: '.$p->getErrorOutput());
        }$results[] = trim($p->getOutput());
    }sort($results);
    $requests = $payment->refunds()->whereIn('status', ['submitted', 'under_review', 'approved'])->count();
    $processed = $payout->fresh()->status === 'processed';
    if ($results !== ['applied', 'blocked'] || ($processed && $requests !== 0) || (! $processed && $requests !== 1)) {
        throw new RuntimeException('Refund reservation and payout spent the same balance.');
    }
    echo 'PASS: simultaneous MariaDB refund reservation and payout were mutually exclusive; no simulated balance was reserved and settled twice.'.PHP_EOL;
} elseif ($mode === 'verify') {
    $payment = Payment::where('task_assignment_id', $context['assignment'])->firstOrFail();
    if ($payment->status !== 'partially_refunded' || $payment->refunded_amount !== '100.25' || $payment->payout->status !== 'processed' || $payment->payout->payout_amount !== '850.00' || $payment->transactions()->count() !== 2
       || ! DB::table('refund_requests')->where('payment_id', $payment->id)->whereNotNull('dispute_id')->where('status', 'processed')->exists()
       || DB::table('task_assignments')->where('id', $context['assignment'])->value('status') !== 'completed') {
        throw new RuntimeException('Browser financial workflow incomplete.');
    }
    foreach (DB::table('financial_ledger_entries')->selectRaw('operation_reference, SUM(CASE WHEN entry_type = \'debit\' THEN amount ELSE -amount END) AS balance')->groupBy('operation_reference')->get() as $journal) {
        if (! preg_match('/^-?0(?:\.0+)?$/D', (string) $journal->balance)) {
            throw new RuntimeException('Unbalanced journal.');
        }
    }
    echo 'PASS: real MariaDB completed assignment, failed/success checkout, linked dispute financial review, separate partial refund approval/execution, net payout, balanced journals and unchanged working data.'.PHP_EOL;
} elseif ($mode === 'serve') {
    foreach (['DB_DATABASE' => $database, 'DB_URL' => '', 'APP_URL' => 'http://127.0.0.1:8101', 'SESSION_DRIVER' => 'file', 'CACHE_STORE' => 'database'] as $key => $value) {
        putenv($key.'='.$value);
        $_ENV[$key] = $_SERVER[$key] = $value;
    }
    config(['app.url' => 'http://127.0.0.1:8101', 'session.driver' => 'file', 'cache.default' => 'database']);
    Artisan::call('serve', ['--host' => '127.0.0.1', '--port' => 8101, '--no-reload' => true]);
} else {
    throw new InvalidArgumentException('Use schema, init, race, serve, verify, verify-working, reset-qa-cache or backup-migrate.');
}
