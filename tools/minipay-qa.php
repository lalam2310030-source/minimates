<?php

// Guarded isolated MariaDB QA. Working data is read/snapshotted; only backup-migrate applies additive migrations.
use App\Features\AdminPayouts\PayoutService;
use App\Features\BidAcceptance\BidAcceptanceService;
use App\Features\PaymentMethods\CashService;
use App\Features\Payments\LedgerService;
use App\Features\Payments\PaymentService;
use App\Features\ProviderBidding\BidService;
use App\Features\Refunds\RefundService;
use App\Features\TaskAssignment\TaskAssignmentService;
use App\Features\TaskProgress\TaskProgressService;
use App\Models\Payment;
use App\Models\PaymentOffer;
use App\Models\PaymentTransaction;
use App\Models\PlatformCommissionSetting;
use App\Models\ProviderPayout;
use App\Models\TaskAssignment;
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
$directory = storage_path('app/private/minipay-qa');
if (! is_dir($directory)) {
    mkdir($directory, 0700, true);
}
if (DB::getDriverName() !== 'mysql') {
    throw new RuntimeException('MariaDB/MySQL is required.');
}
$working = DB::getDatabaseName();
$tables = ['users', 'provider_profiles', 'bookings', 'bidding_posts', 'bids', 'task_assignments', 'task_progress_updates', 'task_status_history', 'provider_verification_requests', 'reports', 'admin_audit_logs', 'disputes', 'dispute_messages', 'dispute_evidence', 'dispute_status_history', 'payments', 'payment_transactions', 'refund_requests', 'refund_transactions', 'provider_payouts', 'financial_ledger_entries'];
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
    $backup = $directory.'/before-f831-'.date('Ymd-His').'.sql';
    $dump = PHP_OS_FAMILY === 'Windows' ? 'C:/xampp/mysql/bin/mysqldump.exe' : 'mysqldump';
    (new Process([$dump, '--host='.$config['host'], '--port='.$config['port'], '--user='.$config['username'], '--single-transaction', '--result-file='.$backup, $working], null, ['MYSQL_PWD' => $config['password']]))->mustRun();
    if (! is_file($backup) || filesize($backup) < 100) {
        throw new RuntimeException('A full backup is required.');
    }
    $before = $digests();
    if (Artisan::call('migrate', ['--force' => true]) !== 0 || $before !== $digests()) {
        throw new RuntimeException('Migration/data verification failed; inspect the private backup.');
    }
    echo 'PASS: private full backup, additive F8.3.1 migration and unchanged original values in all 21 existing tables.'.PHP_EOL;
    exit;
}
if ($mode === 'init') {
    if (is_file($contextPath)) {
        throw new RuntimeException('Preserve the existing QA context before a fresh run.');
    }
    $database = 'minimates_f831_qa_'.bin2hex(random_bytes(6));
    $context = ['database' => $database, 'working_database' => $working, 'working_digests' => $digests(), 'working_columns' => $columns];
    DB::statement('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
} else {
    $context = json_decode(file_get_contents($contextPath), true, flags: JSON_THROW_ON_ERROR);
    $database = $context['database'];
    $columns = $context['working_columns'];
}
if (! preg_match('/^minimates_f831_qa_[a-f0-9]{12}$/D', $database) || $database === $working) {
    throw new RuntimeException('Unverified QA database refused.');
}
if (in_array($mode, ['verify', 'verify-working'], true) && $context['working_digests'] !== $digests()) {
    throw new RuntimeException('Working data changed during QA.');
}
if ($mode === 'verify-working') {
    echo 'PASS: original working data in all 21 tables is unchanged.'.PHP_EOL;
    exit;
}
config(['database.connections.mysql.database' => $database, 'database.connections.mysql.url' => null]);
DB::purge('mysql');

function qaAssignment(User $customer, User $provider, string $title, bool $complete = true): TaskAssignment
{
    $post = $customer->biddingPosts()->create(['title' => $title, 'category' => 'plumbing', 'description' => 'Inspect and repair the household plumbing with agreed commission.', 'location' => 'Dhaka', 'budget_min' => 10000, 'budget_max' => 15000, 'preferred_date' => today()->addDays(3), 'bidding_deadline' => now()->addDay()]);
    $bid = app(BidService::class)->submit($provider, $post->id, ['amount' => '12000.00', 'message' => 'I accept the disclosed policy and can complete this repair.', 'commission_policy_id' => PlatformCommissionSetting::latest('id')->value('id')]);
    $a = app(BidAcceptanceService::class)->accept($customer, $post->id, $bid->id);
    if ($complete) {
        app(TaskAssignmentService::class)->acknowledge($provider, $a->id);
        $progress = app(TaskProgressService::class);
        $progress->perform($provider, $a->id, 'start', 0);
        $progress->perform($provider, $a->id, 'submitCompletion', 1, 'The service is finished and ready for customer confirmation.');
        $progress->perform($customer, $a->id, 'confirmCompletion', 2);
    }

    return $a->fresh();
}

if ($mode === 'init') {
    $paths = array_map(fn ($path) => str_replace('\\', '/', $path), glob(database_path('migrations/*.php')));
    $paths = array_values(array_filter($paths, fn ($path) => ! str_contains($path, '000005_upgrade_payment_methods')));
    if (Artisan::call('migrate', ['--path' => $paths, '--realpath' => true, '--force' => true]) !== 0) {
        throw new RuntimeException('F8.3 baseline schema migration failed.');
    }
    foreach (['customer' => 'customer', 'provider' => 'provider', 'admin' => 'admin', 'customer_other' => 'customer', 'provider_other' => 'provider'] as $key => $role) {
        $password = 'Aa1!'.bin2hex(random_bytes(16));
        $user = User::factory()->create(['account_type' => $role, 'name' => ucwords(str_replace('_', ' ', $key)).' F831 QA', 'email' => $key.'@f831.example.test', 'password' => $password]);
        $context['accounts'][$key] = ['id' => $user->id, 'email' => $user->email, 'password' => $password];
    }
    $customer = User::findOrFail($context['accounts']['customer']['id']);
    $provider = User::findOrFail($context['accounts']['provider']['id']);
    // Seed an actual F8.3-shaped historical obligation before applying the upgrade.
    $post = $customer->biddingPosts()->create(['title' => 'Preserved F8.3 legacy service', 'category' => 'plumbing', 'description' => 'Historical service preserved through the payment upgrade.', 'location' => 'Dhaka', 'budget_min' => 500, 'budget_max' => 2000, 'preferred_date' => today(), 'bidding_deadline' => now()->subDay(), 'status' => 'closed']);
    $bid = $provider->bids()->create(['post_id' => $post->id, 'amount' => '950.25', 'message' => 'Original zero-fee agreement, without a known payment method.', 'status' => 'submitted']);
    $a = TaskAssignment::create(['post_id' => $post->id, 'accepted_bid_id' => $bid->id, 'provider_id' => $provider->id, 'status' => 'completed', 'selected_at' => now()->subDays(2), 'completed_at' => now()->subDay()]);
    $payment = new Payment;
    $payment->forceFill(['reference' => 'SIM-LEGACY-PRESERVED', 'customer_id' => $customer->id, 'provider_id' => $provider->id, 'accepted_bid_id' => $bid->id, 'task_assignment_id' => $a->id, 'amount' => '950.25', 'status' => 'paid', 'paid_at' => now()->subDay()])->save();
    $transaction = new PaymentTransaction;
    $transaction->forceFill(['payment_id' => $payment->id, 'reference' => 'SIM-LEGACY-ATTEMPT', 'idempotency_key' => (string) Str::uuid(), 'amount' => '950.25', 'outcome' => 'succeeded', 'processed_at' => now()->subDay()])->save();
    $payout = new ProviderPayout;
    $payout->forceFill(['reference' => 'SIM-LEGACY-PAYOUT', 'payment_id' => $payment->id, 'task_assignment_id' => $a->id, 'provider_id' => $provider->id, 'gross_amount' => '950.25', 'platform_fee' => '0.00', 'payout_amount' => '950.25', 'status' => 'pending'])->save();
    LedgerService::post($payment, $transaction->reference, 'payment_transaction_id', $transaction->id, 95025, true);
    $historicalRefund = DB::table('refund_requests')->insertGetId(['reference' => 'SIM-LEGACY-REFUND', 'payment_id' => $payment->id, 'customer_id' => $customer->id, 'requested_amount' => '100.25', 'reason' => 'Historical separately approved simulated refund.', 'status' => 'processed', 'reviewed_by' => $context['accounts']['admin']['id'], 'reviewed_at' => now()->subHour(), 'decision_reason' => 'Original F8.3 review and separate processing.', 'created_at' => now()->subHour(), 'updated_at' => now()->subHour()]);
    $historicalRefundTransaction = DB::table('refund_transactions')->insertGetId(['refund_request_id' => $historicalRefund, 'payment_id' => $payment->id, 'reference' => 'SIM-LEGACY-RETURN', 'amount' => '100.25', 'status' => 'simulated', 'executed_by' => $context['accounts']['admin']['id'], 'executed_at' => now()->subHour()]);
    LedgerService::post($payment, 'SIM-LEGACY-RETURN', 'refund_transaction_id', $historicalRefundTransaction, 10025, false);
    $payment->forceFill(['status' => 'partially_refunded', 'refunded_amount' => '100.25'])->save();
    $payout->forceFill(['payout_amount' => '850.00'])->save();
    $legacyColumns = [];
    $legacyDigests = [];
    foreach ($tables as $table) {
        $legacyColumns[$table] = Schema::getColumnListing($table);
        $legacyDigests[$table] = hash('sha256', json_encode(DB::table($table)->select($legacyColumns[$table])->orderBy('id')->get(), JSON_THROW_ON_ERROR));
    }
    if (Artisan::call('migrate', ['--force' => true]) !== 0) {
        throw new RuntimeException('Upgrade migration failed.');
    }
    foreach ($tables as $table) {
        if ($legacyDigests[$table] !== hash('sha256', json_encode(DB::table($table)->select($legacyColumns[$table])->orderBy('id')->get(), JSON_THROW_ON_ERROR))) {
            throw new RuntimeException('Legacy data changed: '.$table);
        }
    }
    if ($payment->fresh()->payment_method !== null || $payment->fresh()->commission_amount !== null) {
        throw new RuntimeException('Invented historical method or commission.');
    }
    $context['legacy_payment'] = $payment->id;
    $legacyRefund = app(RefundService::class)->request($customer, $payment->id, ['requested_amount' => '20.00', 'reason' => 'Verify continued legacy zero-fee partial refund compatibility.']);
    $admin = User::findOrFail($context['accounts']['admin']['id']);
    foreach (['review' => 'submitted', 'approve' => 'under_review', 'process' => 'approved'] as $action => $state) {
        app(RefundService::class)->decide($admin, $legacyRefund->id, $action, ['expected_status' => $state, 'reason' => 'Preserve historical snapshots while recording a separate refund.']);
    }
    if ($payout->fresh()->payout_amount !== '830.00' || $payment->fresh()->payment_method !== null || $payment->fresh()->commission_amount !== null) {
        throw new RuntimeException('Legacy partial refund compatibility failed.');
    }
    Schema::create('cache', function (Blueprint $t) {
        $t->string('key')->primary();
        $t->mediumText('value');
        $t->integer('expiration');
    });
    foreach (['minipay', 'cash', 'digital', 'card'] as $method) {
        $a = qaAssignment($customer, $provider, 'F831 '.$method.' browser service', $method !== 'minipay');
        $context['assignments'][$method] = $a->id;
    }
    foreach (['customer', 'customer_other'] as $party) {
        $owner = User::findOrFail($context['accounts'][$party]['id']);
        $a = qaAssignment($owner, $provider, 'F831 offer cap race '.$party);
        $context['offer_race'][$party] = app(PaymentService::class)->initiate($owner, $a->id)->id;
    }
    foreach (['method', 'cash_ack'] as $kind) {
        $a = qaAssignment($customer, $provider, 'F831 '.$kind.' race');
        $context['race'][$kind] = app(PaymentService::class)->initiate($customer, $a->id)->id;
    }
    $offer = new PaymentOffer;
    $offer->forceFill(['title' => 'Isolated concurrency offer', 'code' => 'RACE1', 'eligible_method' => 'minipay', 'discount_type' => 'fixed', 'discount_value' => '100.00', 'maximum_discount' => '100.00', 'minimum_order' => '0.00', 'starts_at' => now()->subHour(), 'ends_at' => now()->addDay(), 'usage_limit' => 1, 'per_customer_limit' => 1, 'status' => 'active', 'funding_source' => 'platform', 'created_by' => $context['accounts']['admin']['id']])->save();
    $context['race_offer'] = $offer->id;
    file_put_contents($contextPath, json_encode($context, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
    echo 'PASS: isolated MariaDB F8.3-to-F8.3.1 migration preserved all legacy values in 21 tables; no invented methods/commission. Five accounts and real workflow/race fixtures ready.'.PHP_EOL;
} elseif ($mode === 'worker') {
    while (microtime(true) < (float) $argv[6]) {
        usleep(1000);
    }
    [$kind, $id, $party, $key] = array_slice($argv, 2, 4);
    $id = (int) $id;
    $actor = User::findOrFail($context['accounts'][$party]['id']);
    try {
        if ($kind === 'offer') {
            app(PaymentService::class)->attempt($actor, $id, $key, true, 'minipay', 'RACE1');
        } elseif ($kind === 'charge') {
            app(PaymentService::class)->attempt($actor, $id, $key, true, 'card');
        } elseif ($kind === 'cash') {
            app(CashService::class)->arrange($actor, $id);
        } elseif ($kind === 'ack') {
            app(CashService::class)->acknowledge($actor, $id, ['idempotency_key' => $key, 'position' => 'acknowledged']);
        } elseif ($kind === 'settle') {
            app(CashService::class)->settle($actor, $id, ['expected_status' => 'cash_acknowledged', 'reason' => 'Concurrent simulated commission settlement verification.']);
        } elseif ($kind === 'refund') {
            app(RefundService::class)->decide($actor, $id, 'process', ['expected_status' => 'approved', 'reason' => 'Concurrent discounted refund processing verification.']);
        } elseif ($kind === 'refund-request') {
            app(RefundService::class)->request($actor, $id, ['requested_amount' => '100.00', 'reason' => 'Concurrent request against simulated settlement exposure.']);
        } elseif ($kind === 'payout') {
            app(PayoutService::class)->process($actor, $id, ['expected_status' => 'pending', 'reason' => 'Concurrent net provider payout verification.']);
        }
        echo 'applied';
    } catch (ValidationException $e) {
        file_put_contents($directory.'/worker-'.$kind.'-'.$id.'.json', json_encode($e->errors(), JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
        echo 'blocked';
    }
} elseif ($mode === 'race') {
    $run = function (array $jobs, array $expected = ['applied', 'blocked']) {
        $workers = [];
        $start = microtime(true) + 1;
        foreach ($jobs as [$kind, $id, $party]) {
            $p = new Process([PHP_BINARY, __FILE__, 'worker', $kind, (string) $id, $party, (string) Str::uuid(), (string) $start]);
            $p->start();
            $workers[] = $p;
        }
        $results = [];
        foreach ($workers as $p) {
            $p->wait();
            if (! $p->isSuccessful()) {
                throw new RuntimeException('QA race worker failed: '.$p->getErrorOutput());
            }
            $results[] = trim($p->getOutput());
        }
        sort($results);
        if ($results !== $expected) {
            throw new RuntimeException('Unexpected race outcome: '.json_encode($results));
        }
    };
    $run([['offer', $context['offer_race']['customer'], 'customer'], ['offer', $context['offer_race']['customer_other'], 'customer_other']]);
    if (DB::table('payment_offer_redemptions')->where('offer_id', $context['race_offer'])->count() !== 1) {
        throw new RuntimeException('Offer usage cap exceeded.');
    }
    $run([['charge', $context['race']['method'], 'customer'], ['cash', $context['race']['method'], 'customer']]);
    $id = $context['race']['cash_ack'];
    app(CashService::class)->arrange(User::findOrFail($context['accounts']['customer']['id']), $id);
    $run([['ack', $id, 'customer'], ['ack', $id, 'provider']], ['applied', 'applied']);
    if (PaymentTransaction::where('payment_id', $id)->count() !== 1 || ProviderPayout::where('payment_id', $id)->exists()) {
        throw new RuntimeException('Cash acknowledgement created duplicate charge or payout.');
    }
    $run([['settle', $id, 'admin'], ['settle', $id, 'admin']]);
    $p = Payment::whereIn('id', $context['offer_race'])->where('status', 'paid')->firstOrFail();
    $owner = $p->customer;
    $admin = User::findOrFail($context['accounts']['admin']['id']);
    $refund = app(RefundService::class)->request($owner, $p->id, ['requested_amount' => '100.00', 'reason' => 'Concurrent discounted refund and payout verification.']);
    foreach (['review' => 'submitted', 'approve' => 'under_review'] as $action => $status) {
        app(RefundService::class)->decide($admin, $refund->id, $action, ['expected_status' => $status, 'reason' => 'Reviewed simulation records for isolated concurrency QA.']);
    }
    $run([['refund', $refund->id, 'admin'], ['refund', $refund->id, 'admin']]);
    $run([['payout', $p->payout->id, 'admin'], ['payout', $p->payout->id, 'admin']]);
    $a = qaAssignment($owner, $p->provider, 'F831 refund reservation exposure race');
    $exposure = app(PaymentService::class)->initiate($owner, $a->id);
    app(PaymentService::class)->attempt($owner, $exposure->id, (string) Str::uuid(), true, 'digital');
    $party = $owner->id === $context['accounts']['customer']['id'] ? 'customer' : 'customer_other';
    $run([['refund-request', $exposure->id, $party], ['payout', $exposure->payout->id, 'admin']]);
    echo 'PASS: MariaDB global offer cap, cash/card exclusion, independent simultaneous acknowledgements, duplicate commission settlement, discounted refund, net payout and refund/payout exposure races.'.PHP_EOL;
} elseif ($mode === 'reset-qa-cache') {
    DB::table('cache')->delete();
} elseif ($mode === 'serve') {
    foreach (['DB_DATABASE' => $database, 'DB_URL' => '', 'APP_URL' => 'http://127.0.0.1:8102', 'SESSION_DRIVER' => 'file', 'CACHE_STORE' => 'database'] as $key => $value) {
        putenv($key.'='.$value);
        $_ENV[$key] = $_SERVER[$key] = $value;
    }
    config(['app.url' => 'http://127.0.0.1:8102', 'session.driver' => 'file', 'cache.default' => 'database']);
    Artisan::call('serve', ['--host' => '127.0.0.1', '--port' => 8102, '--no-reload' => true]);
} elseif ($mode === 'verify') {
    foreach (DB::table('financial_ledger_entries')->selectRaw("operation_reference, SUM(CASE WHEN entry_type = 'debit' THEN amount ELSE -amount END) AS balance")->groupBy('operation_reference')->get() as $journal) {
        if (! preg_match('/^-?0(?:\.0+)?$/D', (string) $journal->balance)) {
            throw new RuntimeException('Unbalanced simulated journal.');
        }
    }
    foreach ($context['assignments'] as $method => $assignment) {
        $p = Payment::where('task_assignment_id', $assignment)->firstOrFail();
        if ($p->payment_method !== $method || ! $p->paid_at || ($method === 'cash' && $p->payout)) {
            throw new RuntimeException('Browser payment flow incomplete: '.$method);
        }
    }
    echo 'PASS: persisted four-method browser flows, cash without payout, balanced journals and unchanged working data.'.PHP_EOL;
} else {
    throw new InvalidArgumentException('Use init, race, serve, verify, verify-working or backup-migrate.');
}
