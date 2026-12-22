<?php

// F8.3.2 QA creates a guarded random MariaDB database; working writes are limited
// to the explicit full-backup/additive-migration/assessment deployment mode.
use App\Features\AdminManagement\ManagementService;
use App\Features\BidAcceptance\BidAcceptanceService;
use App\Features\Disputes\DisputeService;
use App\Features\PaymentMethods\CashService;
use App\Features\Payments\LedgerService;
use App\Features\Payments\PaymentService;
use App\Features\ProviderBidding\BidService;
use App\Features\ProviderCommission\CommissionPaymentService;
use App\Features\Refunds\RefundService;
use App\Features\TaskAssignment\TaskAssignmentService;
use App\Features\TaskProgress\TaskProgressService;
use App\Models\CommissionSettlement;
use App\Models\Payment;
use App\Models\PaymentTransaction;
use App\Models\PlatformCommissionSetting;
use App\Models\ProviderCommissionObligation;
use App\Models\ProviderCommissionPayment;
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
$run = getenv('COMMISSION_QA_RUN') ?: 'commission-qa';
if (! preg_match('/^commission-qa(?:-[a-z0-9-]+)?$/D', $run)) {
    throw new RuntimeException('Use an isolated commission-qa run name.');
}
$directory = storage_path('app/private/'.$run);
if (! is_dir($directory)) {
    mkdir($directory, 0700, true);
}
if (DB::getDriverName() !== 'mysql') {
    throw new RuntimeException('MariaDB/MySQL is required.');
}
$working = DB::getDatabaseName();
$tables = ['users', 'provider_profiles', 'bookings', 'bidding_posts', 'bids', 'task_assignments', 'task_progress_updates', 'task_status_history', 'provider_verification_requests', 'reports', 'admin_audit_logs', 'disputes', 'dispute_messages', 'dispute_evidence', 'dispute_status_history', 'payments', 'payment_transactions', 'refund_requests', 'refund_transactions', 'provider_payouts', 'financial_ledger_entries', 'platform_commission_settings', 'payment_offers', 'payment_offer_redemptions', 'cash_payment_confirmations', 'cash_reconciliations', 'commission_settlements'];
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
    $backup = $directory.'/before-f832-'.date('Ymd-His').'.sql';
    $dump = PHP_OS_FAMILY === 'Windows' ? 'C:/xampp/mysql/bin/mysqldump.exe' : 'mysqldump';
    (new Process([$dump, '--host='.$config['host'], '--port='.$config['port'], '--user='.$config['username'], '--single-transaction', '--result-file='.$backup, $working], null, ['MYSQL_PWD' => $config['password']]))->mustRun();
    if (! is_file($backup) || filesize($backup) < 100) {
        throw new RuntimeException('A full backup is required.');
    }
    $before = $digests();
    if (Artisan::call('migrate', ['--force' => true]) !== 0 || Artisan::call('commissions:sync') !== 0 || $before !== $digests()) {
        throw new RuntimeException('Migration/assessment preservation check failed; inspect the private backup.');
    }
    echo 'PASS: full private backup, additive commission migration and source-backed assessments; original values in all 27 existing application tables unchanged.'.PHP_EOL;
    exit;
}
if ($mode === 'init') {
    if (is_file($contextPath)) {
        throw new RuntimeException('Preserve the existing context before another initialization.');
    }
    $database = 'minimates_f832_qa_'.bin2hex(random_bytes(6));
    $context = ['database' => $database, 'working_database' => $working, 'working_columns' => $columns, 'working_digests' => $digests()];
    DB::statement('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
} else {
    $context = json_decode(file_get_contents($contextPath), true, flags: JSON_THROW_ON_ERROR);
    $database = $context['database'];
    $columns = $context['working_columns'];
}
if (! preg_match('/^minimates_f832_qa_[a-f0-9]{12}$/D', $database) || $database === $working) {
    throw new RuntimeException('Unverified QA database refused.');
}
if (in_array($mode, ['verify', 'verify-working'], true) && $context['working_digests'] !== $digests()) {
    throw new RuntimeException('Working records changed during QA.');
}
if ($mode === 'verify-working') {
    echo 'PASS: original data in all 27 working tables is unchanged.'.PHP_EOL;
    exit;
}
config(['database.connections.mysql.database' => $database, 'database.connections.mysql.url' => null]);
DB::purge('mysql');

function commissionQaAssignment(User $customer, User $provider, string $title, bool $complete = true): TaskAssignment
{
    $post = $customer->biddingPosts()->create(['title' => $title, 'category' => 'plumbing', 'description' => 'A completed service with explicit agreed provider commission.', 'location' => 'Dhaka', 'budget_min' => 10000, 'budget_max' => 15000, 'preferred_date' => today()->addDays(3), 'bidding_deadline' => now()->addDay()]);
    $bid = app(BidService::class)->submit($provider, $post->id, ['amount' => '12000.00', 'message' => 'I accept the disclosed provider-side commission and service terms.', 'commission_policy_id' => PlatformCommissionSetting::latest('id')->value('id')]);
    $a = app(BidAcceptanceService::class)->accept($customer, $post->id, $bid->id);
    if ($complete) {
        app(TaskAssignmentService::class)->acknowledge($provider, $a->id);
        $progress = app(TaskProgressService::class);
        $progress->perform($provider, $a->id, 'start', 0);
        $progress->perform($provider, $a->id, 'submitCompletion', 1, 'Service complete and tested for customer confirmation.');
        $progress->perform($customer, $a->id, 'confirmCompletion', 2);
    }

    return $a->fresh();
}

function commissionQaCash(TaskAssignment $assignment): ProviderCommissionObligation
{
    $p = app(PaymentService::class)->initiate($assignment->post->customer, $assignment->id);
    $cash = app(CashService::class);
    $cash->arrange($p->customer, $p->id);
    foreach ([$p->customer, $p->provider] as $actor) {
        $cash->acknowledge($actor, $p->id, ['idempotency_key' => (string) Str::uuid(), 'position' => 'acknowledged']);
    }

    return ProviderCommissionObligation::where('task_assignment_id', $assignment->id)->firstOrFail();
}

if ($mode === 'init') {
    $paths = array_values(array_filter(array_map(fn ($p) => str_replace('\\', '/', $p), glob(database_path('migrations/*.php'))), fn ($p) => ! str_contains($p, '000006_create_provider_commission')));
    if (Artisan::call('migrate', ['--path' => $paths, '--realpath' => true, '--force' => true]) !== 0) {
        throw new RuntimeException('F8.3.1 baseline migration failed.');
    }
    foreach (['customer' => 'customer', 'provider' => 'provider', 'admin' => 'admin', 'customer_other' => 'customer', 'provider_other' => 'provider'] as $key => $role) {
        $password = 'Aa1!'.bin2hex(random_bytes(16));
        $u = User::factory()->create(['account_type' => $role, 'name' => ucwords(str_replace('_', ' ', $key)).' F832 QA', 'email' => $key.'@f832.example.test', 'password' => $password]);
        $context['accounts'][$key] = ['id' => $u->id, 'email' => $u->email, 'password' => $password];
    }
    $customer = User::findOrFail($context['accounts']['customer']['id']);
    $provider = User::findOrFail($context['accounts']['provider']['id']);
    $admin = User::findOrFail($context['accounts']['admin']['id']);
    foreach (['card', 'cash'] as $method) {
        $post = $customer->biddingPosts()->create(['title' => 'F831 preserved '.$method.' settlement', 'category' => 'plumbing', 'description' => 'Historical source-backed simulation before mandatory commission assessment.', 'location' => 'Dhaka', 'budget_min' => 10000, 'budget_max' => 15000, 'preferred_date' => today(), 'bidding_deadline' => now()->subDay()]);
        $post->forceFill(['status' => 'closed'])->save();
        $bid = $provider->bids()->create(['post_id' => $post->id, 'amount' => '12000.00', 'message' => 'Original agreed commission was ten percent.', 'status' => 'submitted', 'commission_bps' => 1000, 'commission_policy_id' => 1]);
        $a = TaskAssignment::create(['post_id' => $post->id, 'accepted_bid_id' => $bid->id, 'provider_id' => $provider->id, 'status' => 'completed', 'selected_at' => now()->subDays(3), 'completed_at' => now()->subDay(), 'commission_bps' => 1000, 'commission_policy_id' => 1]);
        $p = new Payment;
        $p->forceFill(['reference' => 'SIM-LEGACY-'.strtoupper($method), 'task_assignment_id' => $a->id, 'accepted_bid_id' => $bid->id, 'provider_id' => $provider->id, 'customer_id' => $customer->id, 'amount' => '12000.00', 'commission_bps' => 1000, 'commission_policy_id' => 1, 'commission_amount' => '1200.00', 'provider_net_entitlement' => '10800.00', 'customer_discount_amount' => '0.00', 'customer_payable_amount' => '12000.00', 'snapshot_version' => 'f831', 'payment_method' => $method, 'status' => $method === 'cash' ? 'cash_acknowledged' : 'paid', 'paid_at' => now()->subDay()])->save();
        $txn = new PaymentTransaction;
        $txn->forceFill(['payment_id' => $p->id, 'reference' => 'SIM-LEGACY-TRY-'.strtoupper($method), 'amount' => '12000.00', 'outcome' => 'succeeded', 'idempotency_key' => (string) Str::uuid(), 'payment_method' => $method, 'processed_at' => now()->subDay()])->save();
        $p->refresh();
        LedgerService::collection($p, $txn);
        if ($method === 'card') {
            $out = new ProviderPayout;
            $out->forceFill(['reference' => 'SIM-LEGACY-NET', 'payment_id' => $p->id, 'task_assignment_id' => $a->id, 'provider_id' => $provider->id, 'gross_amount' => '12000.00', 'platform_fee' => '1200.00', 'payout_amount' => '10800.00', 'status' => 'processed', 'processed_by' => $admin->id, 'processed_at' => now()->subDay()])->save();
            LedgerService::post($p, $out->reference, 'provider_payout_id', $out->id, 1080000, false);
        } else {
            foreach (['customer' => $customer, 'provider' => $provider] as $party => $actor) {
                DB::table('cash_payment_confirmations')->insert(['payment_id' => $p->id, 'scope' => 'handover', 'party' => $party, 'actor_id' => $actor->id, 'position' => 'acknowledged', 'idempotency_key' => (string) Str::uuid(), 'created_at' => now()->subDay()]);
            }
            $settle = new CommissionSettlement;
            $settle->forceFill(['payment_id' => $p->id, 'reference' => 'SIM-LEGACY-COM', 'amount' => '1200.00', 'admin_id' => $admin->id, 'reason' => 'Original audited academic commission settlement.', 'created_at' => now()->subDay()])->save();
            LedgerService::legs($p, $settle->reference, 'commission_settlement_id', $settle->id, ['simulated_cash' => 120000], ['commission_receivable' => 120000]);
            ManagementService::audit($admin, 'commission_settled_simulated', 'payment', $p->id, 'outstanding', 'simulated_settled', 'Original source-backed simulation, not actual money.');
        }
        $context['legacy'][$method] = ['assignment' => $a->id, 'payment' => $p->id, 'completed_at' => $a->fresh()->getRawOriginal('completed_at')];
    }
    $legacyColumns = [];
    $legacyDigests = [];
    foreach ($tables as $table) {
        $legacyColumns[$table] = Schema::getColumnListing($table);
        $legacyDigests[$table] = hash('sha256', json_encode(DB::table($table)->select($legacyColumns[$table])->orderBy('id')->get(), JSON_THROW_ON_ERROR));
    }
    if (Artisan::call('migrate', ['--force' => true]) !== 0 || Artisan::call('commissions:sync') !== 0) {
        throw new RuntimeException('Commission upgrade/assessment failed.');
    }
    foreach ($tables as $table) {
        if ($legacyDigests[$table] !== hash('sha256', json_encode(DB::table($table)->select($legacyColumns[$table])->orderBy('id')->get(), JSON_THROW_ON_ERROR))) {
            throw new RuntimeException('Original values changed: '.$table);
        }
    }
    foreach ($context['legacy'] as $method => $legacy) {
        $o = ProviderCommissionObligation::where('task_assignment_id', $legacy['assignment'])->firstOrFail();
        if ($o->status !== 'paid' || $o->financial_status !== 'financially_closed' || TaskAssignment::findOrFail($legacy['assignment'])->getRawOriginal('completed_at') !== $legacy['completed_at']) {
            throw new RuntimeException('Stored historical settlement evidence was not preserved.');
        }
    }
    Schema::create('cache', function (Blueprint $t) {
        $t->string('key')->primary();
        $t->mediumText('value');
        $t->integer('expiration');
    });
    foreach (['cash', 'digital'] as $method) {
        $a = commissionQaAssignment($customer, $provider, 'F832 '.$method.' browser service', $method !== 'cash');
        $context['assignments'][$method] = $a->id;
    }
    foreach (['duplicate', 'admin_competition', 'dispute', 'refund'] as $kind) {
        $a = commissionQaAssignment($customer, $provider, 'F832 '.$kind.' commission race');
        $context['race'][$kind] = commissionQaCash($a)->id;
    }
    file_put_contents($contextPath, json_encode($context, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
    echo 'PASS: isolated MariaDB upgrade preserves all 27 legacy tables, historical withholding/admin simulation and work timestamps; source-backed assessments and browser/race accounts prepared.'.PHP_EOL;
} elseif ($mode === 'worker') {
    while (microtime(true) < (float) $argv[6]) {
        usleep(1000);
    }
    [$kind,$id,$key,$attempt] = array_slice($argv, 2, 4);
    $id = (int) $id;
    $attempt = (int) $attempt;
    $o = ProviderCommissionObligation::findOrFail($id);
    $provider = $o->provider;
    $customer = $o->customer;
    $admin = User::findOrFail($context['accounts']['admin']['id']);
    try {
        if ($kind === 'initiate') {
            app(CommissionPaymentService::class)->initiate($provider, $id, 'digital', $key);
        } elseif ($kind === 'verify') {
            app(CommissionPaymentService::class)->verify($provider, $id, $attempt, true);
        } elseif ($kind === 'admin') {
            app(CashService::class)->settle($admin, $o->payment_id, ['expected_status' => 'cash_acknowledged', 'reason' => 'Competing authorized academic settlement, never real receipt.']);
        } elseif ($kind === 'dispute') {
            app(DisputeService::class)->create($customer, ['service_type' => 'assignment', 'service_id' => $o->task_assignment_id, 'category' => 'quality', 'subject' => 'Concurrent financial review', 'description' => 'Open a genuine service concern while commission verification competes.']);
        } elseif ($kind === 'refund') {
            app(RefundService::class)->request($customer, $o->payment_id, ['requested_amount' => '100.00', 'reason' => 'Concurrent customer refund versus provider commission simulation.']);
        }
        echo 'applied';
    } catch (ValidationException $e) {
        file_put_contents($directory.'/worker-'.$kind.'-'.$id.'.json', json_encode($e->errors()));
        echo 'blocked';
    }
} elseif ($mode === 'race') {
    $run = function (array $jobs, array $allowed = [['applied', 'blocked']]) {
        $workers = [];
        $start = microtime(true) + 1;
        foreach ($jobs as [$kind,$id,$attempt]) {
            $p = new Process([PHP_BINARY, __FILE__, 'worker', $kind, (string) $id, (string) Str::uuid(), (string) $attempt, (string) $start]);
            $p->start();
            $workers[] = $p;
        }
        $results = [];
        foreach ($workers as $p) {
            $p->wait();
            if (! $p->isSuccessful()) {
                throw new RuntimeException('Commission worker failed: '.$p->getErrorOutput());
            }$results[] = trim($p->getOutput());
        }sort($results);
        if (! in_array($results, $allowed, true)) {
            throw new RuntimeException('Unexpected commission race: '.json_encode($results));
        }
    };
    $id = $context['race']['duplicate'];
    $run([['initiate', $id, 0], ['initiate', $id, 0]]);
    $a = ProviderCommissionPayment::where('obligation_id', $id)->sole();
    $run([['verify', $id, $a->id], ['verify', $id, $a->id]], [['applied', 'applied']]);
    if (CommissionSettlement::where('obligation_id', $id)->count() !== 1 || ProviderCommissionObligation::findOrFail($id)->financial_status !== 'financially_closed') {
        throw new RuntimeException('Duplicate commission verification failed.');
    }
    foreach (['admin_competition' => 'admin', 'dispute' => 'dispute', 'refund' => 'refund'] as $key => $kind) {
        $id = $context['race'][$key];
        $o = ProviderCommissionObligation::findOrFail($id);
        $a = app(CommissionPaymentService::class)->initiate($o->provider, $id, 'card', (string) Str::uuid());
        $run([['verify', $id, $a->id], [$kind, $id, 0]], $kind === 'dispute' ? [['applied', 'applied'], ['applied', 'blocked']] : [['applied', 'blocked']]);
        $o->refresh();
        if (CommissionSettlement::where('payment_id', $o->payment_id)->count() > 1) {
            throw new RuntimeException('Commission was settled twice.');
        }
        if ($kind === 'dispute' && $o->financial_status !== 'reconciliation_required') {
            throw new RuntimeException('Open case incorrectly remained financially closed.');
        }
        if ($kind === 'refund' && $o->payment->refunds()->where('status', 'submitted')->exists() && $o->status === 'paid') {
            throw new RuntimeException('Refund and commission consumed conflicting exposure.');
        }
    }
    echo 'PASS: MariaDB competing initiation, idempotent duplicate verification, provider/admin double-collection exclusion, dispute/closure race and refund/commission exposure race.'.PHP_EOL;
} elseif ($mode === 'reset-qa-cache') {
    DB::table('cache')->delete();
} elseif ($mode === 'serve') {
    foreach (['DB_DATABASE' => $database, 'DB_URL' => '', 'APP_URL' => 'http://127.0.0.1:8103', 'SESSION_DRIVER' => 'file', 'CACHE_STORE' => 'database'] as $key => $value) {
        putenv($key.'='.$value);
        $_ENV[$key] = $_SERVER[$key] = $value;
    }
    config(['app.url' => 'http://127.0.0.1:8103', 'session.driver' => 'file', 'cache.default' => 'database']);
    Artisan::call('serve', ['--host' => '127.0.0.1', '--port' => 8103, '--no-reload' => true]);
} elseif ($mode === 'verify') {
    $result = json_decode(file_get_contents($directory.'/browser-results.json'), true, flags: JSON_THROW_ON_ERROR);
    foreach ($context['assignments'] as $method => $assignment) {
        $o = ProviderCommissionObligation::where('task_assignment_id', $assignment)->firstOrFail();
        if ($o->status !== 'paid' || $o->financial_status !== 'financially_closed') {
            throw new RuntimeException('Browser commission/closure flow incomplete: '.$method);
        }
    }
    $cash = ProviderCommissionObligation::where('task_assignment_id', $context['assignments']['cash'])->firstOrFail();
    if ($cash->attempts()->where('status', 'failed')->count() !== 1 || $cash->attempts()->where('status', 'succeeded')->count() !== 1 || $cash->payment->payout || $cash->assignment->completed_at->toIso8601String() !== $result['work_confirmed_at']) {
        throw new RuntimeException('Cash attempt/history/closure invariant failed.');
    }
    $digital = ProviderCommissionObligation::where('task_assignment_id', $context['assignments']['digital'])->firstOrFail();
    if ($digital->settlement_mechanism !== 'withholding' || $digital->attempts()->exists() || $digital->payment->payout->payout_amount !== '10800.00') {
        throw new RuntimeException('Electronic commission was charged twice or net payout changed.');
    }
    foreach (DB::table('financial_ledger_entries')->selectRaw("operation_reference, SUM(CASE WHEN entry_type='debit' THEN amount ELSE -amount END) AS balance")->groupBy('operation_reference')->get() as $j) {
        if (! preg_match('/^-?0(?:\.0+)?$/D', (string) $j->balance)) {
            throw new RuntimeException('Unbalanced commission journal.');
        }
    }
    echo 'PASS: native browser cash/card commission failure/retry/success, electronic withholding without second charge, closed assignments, original work timestamp and balanced journals; working data unchanged.'.PHP_EOL;
} else {
    throw new InvalidArgumentException('Use init, race, serve, verify, verify-working, reset-qa-cache or backup-migrate.');
}
