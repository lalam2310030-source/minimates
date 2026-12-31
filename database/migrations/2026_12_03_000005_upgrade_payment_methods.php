<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_commission_settings', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('rate_bps');
            $t->string('reason', 2000);
            $t->integer('created_by')->nullable();
            $t->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $t->timestamp('created_at')->useCurrent();
        });
        DB::table('platform_commission_settings')->insert(['rate_bps' => 1000, 'reason' => 'F8.3.1 demonstration fallback: 10% for new proposals only; legacy agreements remain zero fee.', 'created_at' => now()]);
        foreach (['bids', 'task_assignments'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->foreignId('commission_policy_id')->nullable()->constrained('platform_commission_settings')->restrictOnDelete();
                $t->unsignedInteger('commission_bps')->nullable();
            });
        }
        Schema::create('payment_offers', function (Blueprint $t) {
            $t->id();
            $t->string('title', 120);
            $t->string('code', 40)->unique();
            $t->unsignedInteger('version')->default(0);
            $t->enum('eligible_method', ['digital', 'card', 'minipay']);
            $t->enum('discount_type', ['fixed', 'percentage']);
            $t->decimal('discount_value', 12, 2);
            $t->decimal('maximum_discount', 12, 2);
            $t->decimal('minimum_order', 12, 2)->default(0);
            $t->dateTime('starts_at');
            $t->dateTime('ends_at');
            $t->unsignedInteger('usage_limit');
            $t->unsignedInteger('per_customer_limit');
            $t->boolean('first_payment_only')->default(false);
            $t->enum('status', ['inactive', 'active'])->default('inactive');
            $t->enum('funding_source', ['platform'])->default('platform');
            $t->integer('created_by');
            $t->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $t->timestamps();
            $t->index(['status', 'eligible_method', 'ends_at']);
        });
        $this->dropCheck('payments');
        Schema::table('payments', function (Blueprint $t) {
            $t->enum('status', ['pending', 'failed', 'paid', 'partially_refunded', 'refunded', 'pending_cash_confirmation', 'cash_acknowledged'])->default('pending')->change();
            $t->enum('payment_method', ['cash', 'digital', 'card', 'minipay'])->nullable()->index();
            $t->string('snapshot_version', 30)->nullable();
            $t->foreignId('commission_policy_id')->nullable()->constrained('platform_commission_settings')->restrictOnDelete();
            $t->unsignedInteger('commission_bps')->nullable();
            $t->decimal('commission_amount', 12, 2)->nullable();
            $t->decimal('provider_net_entitlement', 12, 2)->nullable();
            $t->decimal('customer_discount_amount', 12, 2)->nullable();
            $t->decimal('customer_payable_amount', 12, 2)->nullable();
            $t->foreignId('applied_offer_id')->nullable()->constrained('payment_offers')->restrictOnDelete();
            $t->string('offer_funding_source', 20)->nullable();
            $t->decimal('commission_reversed', 12, 2)->default(0);
            $t->decimal('promotion_reversed', 12, 2)->default(0);
            $t->decimal('provider_reversed', 12, 2)->default(0);
        });
        Schema::table('payment_transactions', function (Blueprint $t) {
            $t->enum('payment_method', ['cash', 'digital', 'card', 'minipay'])->nullable();
            $t->foreignId('offer_id')->nullable()->constrained('payment_offers')->restrictOnDelete();
            $t->decimal('discount_amount', 12, 2)->nullable();
        });
        Schema::create('payment_offer_redemptions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('offer_id')->constrained('payment_offers')->restrictOnDelete();
            $t->foreignId('payment_id')->unique()->constrained()->restrictOnDelete();
            $t->foreignId('payment_transaction_id')->unique()->constrained()->restrictOnDelete();
            $t->integer('customer_id');
            $t->foreign('customer_id')->references('id')->on('users')->restrictOnDelete();
            $t->decimal('discount_amount', 12, 2);
            $t->timestamp('created_at')->useCurrent();
            $t->index(['offer_id', 'customer_id']);
            $t->foreign(['payment_transaction_id', 'payment_id'], 'redemption_transaction_payment_fk')->references(['id', 'payment_id'])->on('payment_transactions')->restrictOnDelete();
            $t->foreign(['payment_id', 'customer_id'], 'redemption_customer_fk')->references(['id', 'customer_id'])->on('payments')->restrictOnDelete();
        });
        Schema::create('cash_payment_confirmations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('payment_id')->constrained()->restrictOnDelete();
            $t->foreignId('refund_request_id')->nullable()->constrained()->restrictOnDelete();
            $t->string('scope', 40);
            $t->enum('party', ['customer', 'provider']);
            $t->integer('actor_id');
            $t->foreign('actor_id')->references('id')->on('users')->restrictOnDelete();
            $t->enum('position', ['acknowledged', 'disputed']);
            $t->uuid('idempotency_key')->unique();
            $t->timestamp('created_at')->useCurrent();
            $t->unique(['payment_id', 'scope', 'party'], 'cash_party_once');
            $t->foreign(['refund_request_id', 'payment_id'], 'cash_refund_payment_fk')->references(['id', 'payment_id'])->on('refund_requests')->restrictOnDelete();
        });
        Schema::create('cash_reconciliations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('payment_id')->constrained()->restrictOnDelete();
            $t->foreignId('refund_request_id')->nullable()->constrained()->restrictOnDelete();
            $t->string('scope', 40);
            $t->integer('admin_id');
            $t->foreign('admin_id')->references('id')->on('users')->restrictOnDelete();
            $t->text('reason');
            $t->timestamp('created_at')->useCurrent();
            $t->unique(['payment_id', 'scope']);
        });
        Schema::create('commission_settlements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('payment_id')->unique()->constrained()->restrictOnDelete();
            $t->string('reference', 45)->unique();
            $t->decimal('amount', 12, 2);
            $t->enum('processing_mode', ['simulated'])->default('simulated');
            $t->integer('admin_id');
            $t->foreign('admin_id')->references('id')->on('users')->restrictOnDelete();
            $t->text('reason');
            $t->timestamp('created_at')->useCurrent();
            $t->unique(['id', 'payment_id'], 'commission_origin_unique');
        });
        Schema::table('refund_transactions', function (Blueprint $t) {
            $t->enum('processing_kind', ['electronic_simulated', 'cash_return_acknowledged'])->nullable();
            $t->decimal('commission_adjustment', 12, 2)->nullable();
            $t->decimal('promotion_adjustment', 12, 2)->nullable();
            $t->decimal('provider_adjustment', 12, 2)->nullable();
        });
        $this->dropCheck('provider_payouts');
        $this->dropCheck('financial_ledger_entries');
        Schema::table('financial_ledger_entries', function (Blueprint $t) {
            $t->enum('account_type', ['simulated_cash', 'provider_payable', 'commission_income', 'promotion_expense', 'commission_receivable'])->change();
            $t->foreignId('commission_settlement_id')->nullable()->constrained()->restrictOnDelete();
            $t->foreign(['commission_settlement_id', 'payment_id'], 'ledger_commission_origin_fk')->references(['id', 'payment_id'])->on('commission_settlements')->restrictOnDelete();
        });
        $this->check('provider_payouts', 'gross_amount > 0 AND platform_fee >= 0 AND platform_fee <= gross_amount AND payout_amount >= 0 AND payout_amount <= gross_amount - platform_fee');
        $this->check('payments', 'amount > 0 AND refunded_amount >= 0 AND refunded_amount <= amount');
        $this->check('financial_ledger_entries', 'amount > 0 AND ((payment_transaction_id IS NOT NULL) + (refund_transaction_id IS NOT NULL) + (provider_payout_id IS NOT NULL) + (commission_settlement_id IS NOT NULL)) = 1');
        $this->check('payment_offers', 'discount_value > 0 AND maximum_discount > 0 AND minimum_order >= 0 AND usage_limit > 0 AND per_customer_limit > 0 AND ends_at > starts_at AND (discount_type <> \'percentage\' OR discount_value <= 100)');
        $this->check('platform_commission_settings', 'rate_bps >= 0 AND rate_bps <= 10000');
        $this->check('commission_settlements', 'amount > 0');
        $this->check('payments', 'snapshot_version IS NULL OR (commission_bps IS NOT NULL AND commission_amount IS NOT NULL AND provider_net_entitlement IS NOT NULL AND customer_discount_amount IS NOT NULL AND customer_payable_amount IS NOT NULL AND commission_reversed >= 0 AND commission_reversed <= commission_amount AND promotion_reversed >= 0 AND promotion_reversed <= customer_discount_amount AND provider_reversed >= 0 AND provider_reversed <= provider_net_entitlement)', 'snapshots');
        $this->check('payments', 'customer_payable_amount IS NULL OR (customer_discount_amount IS NOT NULL AND customer_payable_amount > 0 AND ROUND(customer_payable_amount * 100) = ROUND(amount * 100) - ROUND(customer_discount_amount * 100) AND refunded_amount <= customer_payable_amount)', 'payable');
        $this->check('payments', '(snapshot_version IS NULL OR (commission_bps >= 0 AND commission_bps <= 10000 AND commission_amount >= 0 AND commission_amount <= amount AND ROUND(provider_net_entitlement * 100) = ROUND(amount * 100) - ROUND(commission_amount * 100) AND customer_discount_amount >= 0 AND customer_discount_amount < amount AND ROUND(customer_payable_amount * 100) = ROUND(amount * 100) - ROUND(customer_discount_amount * 100) AND refunded_amount <= customer_payable_amount))', 'upgrade');
    }

    private function dropCheck(string $table): void
    {
        if (DB::getDriverName() === 'mysql') {
            $version = DB::selectOne('SELECT VERSION() AS version')->version;
            $kind = stripos($version, 'MariaDB') !== false ? 'CONSTRAINT' : 'CHECK';
            DB::statement("ALTER TABLE $table DROP $kind {$table}_finance_check");
        } else {
            foreach (['insert', 'update'] as $op) {
                DB::unprepared("DROP TRIGGER IF EXISTS {$table}_finance_$op");
            }
        }
    }

    private function check(string $table, string $condition, string $suffix = 'finance'): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE $table ADD CONSTRAINT {$table}_{$suffix}_check CHECK ($condition)");
        } else {
            $columns = Schema::getColumnListing($table);
            usort($columns, fn ($a, $b) => strlen($b) <=> strlen($a));
            $condition = preg_replace('/\b('.implode('|', $columns).')\b/', 'NEW.$1', $condition);
            foreach (['INSERT', 'UPDATE'] as $op) {
                DB::unprepared('CREATE TRIGGER '.$table.'_'.$suffix.'_'.strtolower($op)." BEFORE $op ON $table WHEN NOT ($condition) BEGIN SELECT RAISE(ABORT, 'Financial constraint violated'); END");
            }
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Payment upgrade preserves historical snapshots. Restore a reviewed backup or use a forward migration; destructive rollback is disabled.');
    }
};
