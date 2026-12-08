<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('provider_commission_obligations', function (Blueprint $t) {
            $t->id();
            $t->string('reference', 45)->unique();
            $t->foreignId('task_assignment_id')->unique()->constrained()->restrictOnDelete();
            $t->integer('accepted_bid_id');
            $t->integer('provider_id');
            $t->integer('customer_id');
            $t->foreign('customer_id')->references('id')->on('users')->restrictOnDelete();
            $t->foreign(['task_assignment_id', 'accepted_bid_id', 'provider_id'], 'commission_assignment_identity_fk')->references(['id', 'accepted_bid_id', 'provider_id'])->on('task_assignments')->restrictOnDelete()->restrictOnUpdate();
            $t->foreignId('payment_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $t->foreign(['payment_id', 'task_assignment_id', 'provider_id'], 'commission_payment_identity_fk')->references(['id', 'task_assignment_id', 'provider_id'])->on('payments')->restrictOnDelete();
            $t->foreignId('commission_policy_id')->nullable()->constrained('platform_commission_settings')->restrictOnDelete();
            $t->unsignedInteger('commission_bps');
            $t->decimal('gross_amount', 12, 2);
            $t->decimal('commission_amount', 12, 2);
            $t->decimal('provider_net_entitlement', 12, 2);
            $t->decimal('commission_reversed', 12, 2)->default(0);
            $t->decimal('amount_settled', 12, 2)->default(0);
            $t->enum('status', ['not_due', 'due', 'payment_pending', 'paid', 'failed', 'on_hold']);
            $t->enum('financial_status', ['open', 'awaiting_commission', 'financially_closed', 'reconciliation_required'])->default('open');
            $t->enum('processing_mode', ['simulated'])->default('simulated');
            $t->enum('currency', ['BDT'])->default('BDT');
            $t->enum('settlement_mechanism', ['withholding', 'provider_simulation', 'admin_simulation', 'zero_fee', 'fully_refunded'])->nullable();
            $t->string('settlement_reference', 45)->nullable();
            $t->timestamp('settled_at')->nullable();
            $t->timestamp('first_closed_at')->nullable();
            $t->timestamp('last_reopened_at')->nullable();
            $t->string('hold_reason', 500)->nullable();
            $t->timestamps();
            $t->unique(['id', 'provider_id'], 'commission_obligation_provider_unique');
            $t->index(['provider_id', 'status', 'id'], 'commission_provider_status_index');
            $t->index(['financial_status', 'id']);
        });
        Schema::create('provider_commission_payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('obligation_id')->constrained('provider_commission_obligations')->restrictOnDelete();
            $t->integer('provider_id');
            $t->foreign(['obligation_id', 'provider_id'], 'commission_attempt_provider_fk')->references(['id', 'provider_id'])->on('provider_commission_obligations')->restrictOnDelete();
            $t->string('reference', 45)->unique();
            $t->uuid('idempotency_key')->unique();
            $t->enum('method', ['digital', 'card']);
            $t->enum('processing_mode', ['simulated'])->default('simulated');
            $t->enum('currency', ['BDT'])->default('BDT');
            $t->decimal('amount', 12, 2);
            $t->enum('status', ['pending', 'succeeded', 'failed', 'cancelled'])->default('pending');
            $t->unsignedBigInteger('successful_obligation_id')->nullable()->storedAs("CASE WHEN status = 'succeeded' THEN obligation_id ELSE NULL END")->unique();
            $t->unsignedBigInteger('pending_obligation_id')->nullable()->storedAs("CASE WHEN status = 'pending' THEN obligation_id ELSE NULL END")->unique();
            $t->timestamp('verified_at')->nullable();
            $t->string('result_note', 500)->nullable();
            $t->timestamps();
            $t->unique(['id', 'obligation_id', 'provider_id'], 'commission_attempt_identity_unique');
            $t->index(['obligation_id', 'id']);
        });
        Schema::create('commission_obligation_history', function (Blueprint $t) {
            $t->id();
            $t->foreignId('obligation_id')->constrained('provider_commission_obligations')->restrictOnDelete();
            $t->integer('actor_id')->nullable();
            $t->foreign('actor_id')->references('id')->on('users')->restrictOnDelete();
            $t->string('event', 60);
            $t->json('metadata');
            $t->timestamp('created_at')->useCurrent();
            $t->index(['obligation_id', 'id']);
        });
        $this->dropCheck('commission_settlements');
        Schema::table('commission_settlements', function (Blueprint $t) {
            $t->integer('admin_id')->nullable()->change();
            $t->integer('provider_id')->nullable();
            $t->foreign('provider_id')->references('id')->on('users')->restrictOnDelete();
            $t->foreignId('obligation_id')->nullable()->unique()->constrained('provider_commission_obligations')->restrictOnDelete();
            $t->foreignId('provider_commission_payment_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $t->enum('method', ['digital', 'card'])->nullable();
            $t->foreign(['provider_commission_payment_id', 'obligation_id', 'provider_id'], 'commission_settlement_attempt_fk')->references(['id', 'obligation_id', 'provider_id'])->on('provider_commission_payments')->restrictOnDelete();
        });
        $this->check('commission_settlements', 'amount > 0 AND ((admin_id IS NOT NULL AND provider_commission_payment_id IS NULL) OR (admin_id IS NULL AND provider_id IS NOT NULL AND obligation_id IS NOT NULL AND provider_commission_payment_id IS NOT NULL AND method IS NOT NULL))');
        $this->check('provider_commission_payments', "amount > 0 AND (status <> 'succeeded' OR verified_at IS NOT NULL)");
        $this->check('provider_commission_obligations', "gross_amount > 0 AND commission_bps >= 0 AND commission_bps <= 10000 AND commission_amount >= 0 AND commission_amount <= gross_amount AND ROUND(provider_net_entitlement * 100) = ROUND(gross_amount * 100) - ROUND(commission_amount * 100) AND commission_reversed >= 0 AND commission_reversed <= commission_amount AND amount_settled >= 0 AND ROUND(amount_settled * 100) <= ROUND(commission_amount * 100) - ROUND(commission_reversed * 100) AND (status <> 'paid' OR settled_at IS NOT NULL) AND (financial_status <> 'financially_closed' OR (first_closed_at IS NOT NULL AND payment_id IS NOT NULL AND status IN ('paid','not_due')))");
    }

    private function dropCheck(string $table): void
    {
        if (DB::getDriverName() === 'mysql') {
            $kind = stripos(DB::selectOne('SELECT VERSION() AS version')->version, 'MariaDB') !== false ? 'CONSTRAINT' : 'CHECK';
            DB::statement("ALTER TABLE $table DROP $kind {$table}_finance_check");
        } else {
            foreach (['insert', 'update'] as $op) {
                DB::unprepared("DROP TRIGGER IF EXISTS {$table}_finance_$op");
            }
        }
    }

    private function check(string $table, string $condition): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE $table ADD CONSTRAINT {$table}_finance_check CHECK ($condition)");
        } else {
            $columns = Schema::getColumnListing($table);
            usort($columns, fn ($a, $b) => strlen($b) <=> strlen($a));
            $condition = preg_replace('/\b('.implode('|', $columns).')\b/', 'NEW.$1', $condition);
            foreach (['INSERT', 'UPDATE'] as $op) {
                DB::unprepared('CREATE TRIGGER '.$table.'_finance_'.strtolower($op)." BEFORE $op ON $table WHEN NOT ($condition) BEGIN SELECT RAISE(ABORT, 'Commission constraint violated'); END");
            }
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Commission assessments and closure history must be preserved. Use a reviewed backup or forward migration.');
    }
};
