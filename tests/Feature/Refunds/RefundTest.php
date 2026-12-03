<?php

namespace Tests\Feature\Refunds;

use App\Features\AdminDisputes\AdminDisputeService;
use App\Features\AdminPayouts\PayoutService;
use App\Features\Disputes\DisputeService;
use App\Features\Payments\PaymentService;
use App\Features\Refunds\RefundService;
use App\Models\AdminAuditLog;
use App\Models\RefundRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Payments\FinanceFixtures;
use Tests\TestCase;

class RefundTest extends TestCase
{
    use FinanceFixtures, RefreshDatabase;

    public function test_customer_requests_review_approval_and_separate_partial_refund_execution(): void
    {
        $payment = $this->paid();
        $this->actingAs($payment->customer)->post('/payments/'.$payment->id.'/refund', ['requested_amount' => '100.25', 'reason' => 'Please review this simulated service refund request.', 'confirmed' => '1', 'customer_id' => 999, 'status' => 'processed'])->assertRedirect();
        $refund = RefundRequest::sole();
        $this->assertSame($payment->customer_id, $refund->customer_id);
        $this->assertSame('submitted', $refund->status);
        $admin = $this->approve($refund);
        $this->assertSame('paid', $payment->fresh()->status);
        $this->assertDatabaseCount('refund_transactions', 0);
        $this->actingAs($admin)->post('/admin/refunds/'.$refund->id.'/process', $this->decision('approved'))->assertRedirect();
        $this->assertSame('100.25', $payment->fresh()->refunded_amount);
        $this->assertSame('partially_refunded', $payment->fresh()->status);
        $this->assertSame('850.00', $payment->payout->fresh()->payout_amount);
        $this->assertDatabaseCount('refund_transactions', 1);
        $this->assertDatabaseCount('financial_ledger_entries', 4);
        $this->assertDatabaseCount('admin_audit_logs', 3);
        $this->postJson('/admin/refunds/'.$refund->id.'/process', $this->decision('approved'))->assertUnprocessable();
        $this->actingAs($payment->customer)->get('/refunds/'.$refund->id)->assertSee('No actual money was refunded.')->assertSee('BDT 100.25');
    }

    public function test_unpaid_excess_wrong_owner_zero_duplicate_and_invalid_money_are_rejected(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $a = $this->ready('completed');
        $unpaid = app(PaymentService::class)->initiate($a->post->customer, $a->id);
        $this->actingAs($unpaid->customer)->postJson('/payments/'.$unpaid->id.'/refund', ['requested_amount' => '1.00', 'reason' => 'Please review this service concern.', 'confirmed' => '1'])->assertUnprocessable();
        $payment = $this->paid();
        $this->actingAs($payment->customer);
        foreach (['0', '951.00', '0.001', '1e2', '-1.00'] as $value) {
            $this->postJson('/payments/'.$payment->id.'/refund', ['requested_amount' => $value, 'reason' => 'Please review this service concern.', 'confirmed' => '1'])->assertUnprocessable();
        }
        $this->actingAs(User::factory()->create())->post('/payments/'.$payment->id.'/refund', ['requested_amount' => '1.00', 'reason' => 'An unrelated refund request.', 'confirmed' => '1'])->assertForbidden();
        $this->refund($payment);
        $this->actingAs($payment->customer)->postJson('/payments/'.$payment->id.'/refund', ['requested_amount' => '1.00', 'reason' => 'Please review another open service concern.', 'confirmed' => '1'])->assertUnprocessable();
        $this->assertDatabaseCount('refund_requests', 1);
    }

    public function test_full_refund_after_partial_refund_preserves_history_and_cancels_unpaid_payout(): void
    {
        $payment = $this->paid('1.00');
        $service = app(RefundService::class);
        foreach (['0.29', '0.71'] as $amount) {
            $refund = $this->refund($payment->fresh(), $amount);
            $admin = $this->approve($refund);
            $service->decide($admin, $refund->id, 'process', $this->decision('approved'));
        }
        $this->assertSame('1.00', $payment->fresh()->refunded_amount);
        $this->assertSame('refunded', $payment->fresh()->status);
        $this->assertSame('cancelled', $payment->payout->fresh()->status);
        $this->assertSame('0.00', $payment->payout->fresh()->payout_amount);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'payout_status_changed', 'target_id' => $payment->payout->id]);
        $this->assertDatabaseCount('refund_transactions', 2);
        $this->assertDatabaseCount('payment_transactions', 1);
        $this->assertDatabaseCount('financial_ledger_entries', 6);
    }

    public function test_refund_review_rejection_requires_reason_and_does_not_execute(): void
    {
        $payment = $this->paid();
        $refund = $this->refund($payment);
        $admin = $this->admin();
        $this->actingAs($payment->customer)->post('/admin/refunds/'.$refund->id.'/approve', $this->decision('under_review'))->assertForbidden();
        $this->actingAs($admin)->postJson('/admin/refunds/'.$refund->id.'/approve', $this->decision('submitted'))->assertUnprocessable();
        $this->post('/admin/refunds/'.$refund->id.'/review', $this->decision('submitted'))->assertRedirect();
        $this->postJson('/admin/refunds/'.$refund->id.'/reject', $this->decision('under_review', ['reason' => '']))->assertUnprocessable();
        $this->post('/admin/refunds/'.$refund->id.'/reject', $this->decision('under_review'))->assertRedirect();
        $this->assertSame('rejected', $refund->fresh()->status);
        $this->assertDatabaseCount('refund_transactions', 0);
        $this->get('/admin/refunds/'.$refund->id)->assertSee('refund rejected');
    }

    public function test_processed_payout_blocks_refund_without_settlement_adjustment(): void
    {
        $payment = $this->paid();
        $admin = $this->admin();
        app(PayoutService::class)->process($admin, $payment->payout->id, $this->decision('pending'));
        $this->actingAs($payment->customer)->postJson('/payments/'.$payment->id.'/refund', ['requested_amount' => '1.00', 'reason' => 'Please review a later settlement concern.', 'confirmed' => '1'])->assertUnprocessable();
        $this->assertDatabaseCount('refund_transactions', 0);
    }

    public function test_audit_failure_rolls_back_refund_balance_transaction_and_ledger(): void
    {
        $payment = $this->paid();
        $refund = $this->refund($payment);
        $admin = $this->approve($refund);
        AdminAuditLog::creating(fn () => DB::statement('INSERT INTO missing_refund_audit_table VALUES (1)'));
        try {
            $this->actingAs($admin)->postJson('/admin/refunds/'.$refund->id.'/process', $this->decision('approved'))->assertUnprocessable()->assertDontSee('missing_refund');
        } finally {
            AdminAuditLog::flushEventListeners();
        }
        $this->assertSame('paid', $payment->fresh()->status);
        $this->assertSame('0.00', $payment->fresh()->refunded_amount);
        $this->assertSame('approved', $refund->fresh()->status);
        $this->assertDatabaseCount('refund_transactions', 0);
        $this->assertDatabaseCount('financial_ledger_entries', 2);
    }

    public function test_dispute_financial_review_is_linked_but_never_automatically_refunded(): void
    {
        $payment = $this->paid();
        $admin = $this->admin();
        $case = app(DisputeService::class)->create($payment->customer, ['service_type' => 'assignment', 'service_id' => $payment->task_assignment_id, 'category' => 'quality', 'subject' => 'Service financial review request', 'description' => 'Please investigate this completed service and record whether manual financial review is justified.']);
        foreach (['review', 'decision-pending', 'resolve'] as $action) {
            app(AdminDisputeService::class)->act($admin, $case->id, $action, ['expected_version' => $case->fresh()->version, 'reason' => 'Reviewed the service and referred the question to separate manual financial review.', 'outcome' => 'manual_financial_review']);
        }
        $before = $case->fresh()->getRawOriginal();
        $this->assertSame('0.00', $payment->fresh()->refunded_amount);
        $this->assertDatabaseCount('refund_transactions', 0);
        $this->actingAs($payment->customer)->postJson('/payments/'.$payment->id.'/refund', ['requested_amount' => '10.00', 'reason' => 'Please review this separate simulated refund request.', 'dispute_id' => 999999, 'confirmed' => '1'])->assertUnprocessable();
        $refund = $this->refund($payment, '10.00', ['dispute_id' => $case->id]);
        $this->approve($refund, $admin);
        app(RefundService::class)->decide($admin, $refund->id, 'process', $this->decision('approved'));
        $this->assertSame($before, $case->fresh()->getRawOriginal());
        $this->assertSame($case->id, $refund->dispute_id);
    }
}
