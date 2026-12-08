<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('task_assignments', fn (Blueprint $t) => $t->unique(['id', 'accepted_bid_id', 'provider_id'], 'assignments_finance_identity_unique'));
        Schema::create('payments', function (Blueprint $t) {
            $t->id();
            $t->string('reference', 45)->unique();
            $t->integer('customer_id');
            $t->integer('provider_id');
            $t->integer('accepted_bid_id');
            $t->unsignedBigInteger('task_assignment_id')->unique();
            $t->foreign('customer_id')->references('id')->on('users')->restrictOnDelete();
            $t->foreign(['task_assignment_id', 'accepted_bid_id', 'provider_id'], 'payments_assignment_identity_fk')->references(['id', 'accepted_bid_id', 'provider_id'])->on('task_assignments')->restrictOnDelete()->restrictOnUpdate();
            $t->decimal('amount', 12, 2);
            $t->decimal('refunded_amount', 12, 2)->default(0);
            $t->enum('currency', ['BDT'])->default('BDT');
            $t->enum('payment_mode', ['simulated'])->default('simulated');
            $t->enum('status', ['pending', 'failed', 'paid', 'partially_refunded', 'refunded'])->default('pending');
            $t->timestamp('paid_at')->nullable();
            $t->timestamps();
            $t->index(['customer_id', 'created_at']);
            $t->index(['status', 'created_at']);
            $t->unique(['id', 'customer_id'], 'payments_customer_identity_unique');
            $t->unique(['id', 'task_assignment_id', 'provider_id'], 'payments_payout_identity_unique');
        });
        Schema::create('payment_transactions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('payment_id')->constrained()->restrictOnDelete();
            $t->string('reference', 45)->unique();
            $t->uuid('idempotency_key')->unique();
            $t->decimal('amount', 12, 2);
            $t->enum('outcome', ['succeeded', 'failed']);
            $t->unsignedBigInteger('successful_payment_id')->nullable()->storedAs("CASE WHEN outcome = 'succeeded' THEN payment_id ELSE NULL END")->unique();
            $t->timestamp('processed_at');
            $t->timestamp('created_at')->useCurrent();
            $t->index(['payment_id', 'id']);
            $t->unique(['id', 'payment_id'], 'payment_transactions_origin_unique');
        });
        Schema::create('refund_requests', function (Blueprint $t) {
            $t->id();
            $t->string('reference', 45)->unique();
            $t->foreignId('payment_id')->constrained()->restrictOnDelete();
            $t->integer('customer_id');
            $t->foreign('customer_id')->references('id')->on('users')->restrictOnDelete();
            $t->foreignId('dispute_id')->nullable()->constrained()->restrictOnDelete();
            $t->decimal('requested_amount', 12, 2);
            $t->text('reason');
            $t->enum('status', ['submitted', 'under_review', 'approved', 'rejected', 'processed'])->default('submitted');
            $t->unsignedBigInteger('unresolved_payment_id')->nullable()->storedAs("CASE WHEN status IN ('submitted', 'under_review', 'approved') THEN payment_id ELSE NULL END")->unique();
            $t->integer('reviewed_by')->nullable();
            $t->foreign('reviewed_by')->references('id')->on('users')->restrictOnDelete();
            $t->timestamp('reviewed_at')->nullable();
            $t->text('decision_reason')->nullable();
            $t->timestamps();
            $t->index(['status', 'created_at']);
            $t->index(['customer_id', 'id']);
            $t->unique(['id', 'payment_id'], 'refund_requests_origin_unique');
            $t->foreign(['payment_id', 'customer_id'], 'refund_customer_identity_fk')->references(['id', 'customer_id'])->on('payments')->restrictOnDelete();
        });
        Schema::create('refund_transactions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('refund_request_id')->unique()->constrained()->restrictOnDelete();
            $t->foreignId('payment_id')->constrained()->restrictOnDelete();
            $t->string('reference', 45)->unique();
            $t->decimal('amount', 12, 2);
            $t->enum('status', ['simulated'])->default('simulated');
            $t->integer('executed_by');
            $t->foreign('executed_by')->references('id')->on('users')->restrictOnDelete();
            $t->timestamp('executed_at');
            $t->timestamp('created_at')->useCurrent();
            $t->unique(['id', 'payment_id'], 'refund_transactions_origin_unique');
            $t->foreign(['refund_request_id', 'payment_id'], 'refund_transaction_origin_fk')->references(['id', 'payment_id'])->on('refund_requests')->restrictOnDelete();
        });
        Schema::create('provider_payouts', function (Blueprint $t) {
            $t->id();
            $t->string('reference', 45)->unique();
            $t->foreignId('payment_id')->unique()->constrained()->restrictOnDelete();
            $t->foreignId('task_assignment_id')->unique()->constrained()->restrictOnDelete();
            $t->integer('provider_id');
            $t->foreign('provider_id')->references('id')->on('users')->restrictOnDelete();
            $t->decimal('gross_amount', 12, 2);
            $t->decimal('platform_fee', 12, 2)->default(0);
            $t->decimal('payout_amount', 12, 2);
            $t->enum('status', ['pending', 'processed', 'cancelled'])->default('pending');
            $t->integer('processed_by')->nullable();
            $t->foreign('processed_by')->references('id')->on('users')->restrictOnDelete();
            $t->timestamp('processed_at')->nullable();
            $t->timestamps();
            $t->index(['provider_id', 'created_at']);
            $t->index(['status', 'created_at']);
            $t->unique(['id', 'payment_id'], 'provider_payouts_origin_unique');
            $t->foreign(['payment_id', 'task_assignment_id', 'provider_id'], 'payout_payment_identity_fk')->references(['id', 'task_assignment_id', 'provider_id'])->on('payments')->restrictOnDelete();
        });
        Schema::create('financial_ledger_entries', function (Blueprint $t) {
            $t->id();
            $t->string('operation_reference', 45);
            $t->foreignId('payment_id')->constrained()->restrictOnDelete();
            $t->foreignId('payment_transaction_id')->nullable()->constrained()->restrictOnDelete();
            $t->foreignId('refund_transaction_id')->nullable()->constrained()->restrictOnDelete();
            $t->foreignId('provider_payout_id')->nullable()->constrained('provider_payouts')->restrictOnDelete();
            $t->enum('account_type', ['simulated_cash', 'provider_payable']);
            $t->enum('entry_type', ['debit', 'credit']);
            $t->decimal('amount', 12, 2);
            $t->enum('currency', ['BDT'])->default('BDT');
            $t->timestamp('occurred_at');
            $t->timestamp('created_at')->useCurrent();
            $t->unique(['operation_reference', 'account_type', 'entry_type'], 'ledger_operation_leg_unique');
            $t->index(['payment_id', 'id']);
            $t->foreign(['payment_transaction_id', 'payment_id'], 'ledger_collection_origin_fk')->references(['id', 'payment_id'])->on('payment_transactions')->restrictOnDelete();
            $t->foreign(['refund_transaction_id', 'payment_id'], 'ledger_refund_origin_fk')->references(['id', 'payment_id'])->on('refund_transactions')->restrictOnDelete();
            $t->foreign(['provider_payout_id', 'payment_id'], 'ledger_payout_origin_fk')->references(['id', 'payment_id'])->on('provider_payouts')->restrictOnDelete();
        });
        $checks = ['payments' => 'amount > 0 AND refunded_amount >= 0 AND refunded_amount <= amount',
            'payment_transactions' => 'amount > 0', 'refund_requests' => 'requested_amount > 0', 'refund_transactions' => 'amount > 0',
            'provider_payouts' => 'gross_amount > 0 AND platform_fee = 0 AND payout_amount >= 0 AND payout_amount <= gross_amount',
            'financial_ledger_entries' => 'amount > 0 AND ((payment_transaction_id IS NOT NULL) + (refund_transaction_id IS NOT NULL) + (provider_payout_id IS NOT NULL)) = 1'];
        foreach ($checks as $table => $condition) {
            if (DB::getDriverName() === 'mysql') {
                DB::statement("ALTER TABLE $table ADD CONSTRAINT {$table}_finance_check CHECK ($condition)");
            } else {
                $sqliteCondition = preg_replace('/\b(amount|refunded_amount|requested_amount|gross_amount|platform_fee|payout_amount|payment_transaction_id|refund_transaction_id|provider_payout_id)\b/', 'NEW.$1', $condition);
                foreach (['INSERT', 'UPDATE'] as $operation) {
                    DB::unprepared('CREATE TRIGGER '.$table.'_finance_'.strtolower($operation)." BEFORE $operation ON $table WHEN NOT ($sqliteCondition) BEGIN SELECT RAISE(ABORT, 'Financial constraint violated'); END");
                }
            }
        }
    }

    public function down(): void
    {
        $tables = ['financial_ledger_entries', 'provider_payouts', 'refund_transactions', 'refund_requests', 'payment_transactions', 'payments'];
        foreach ($tables as $table) {
            if (DB::table($table)->exists()) {
                throw new RuntimeException('Simulation finance records exist. Preserve and review before rollback.');
            }
        }
        foreach ($tables as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('task_assignments', fn (Blueprint $t) => $t->dropUnique('assignments_finance_identity_unique'));
    }
};
