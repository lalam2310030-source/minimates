<?php

namespace Tests\Feature\ProviderPayouts;

use App\Features\Disputes\DisputeService;
use App\Features\Refunds\RefundService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Payments\FinanceFixtures;
use Tests\TestCase;

class PayoutTest extends TestCase
{
    use FinanceFixtures, RefreshDatabase;

    public function test_admin_records_zero_fee_net_payout_and_provider_views_only_owned_records(): void
    {
        $payment = $this->paid();
        $refund = $this->refund($payment, '50.25');
        $admin = $this->approve($refund);
        app(RefundService::class)->decide($admin, $refund->id, 'process', $this->decision('approved'));
        $payout = $payment->payout->fresh();
        $this->assertSame('900.00', $payout->payout_amount);
        $this->assertSame('0.00', $payout->platform_fee);
        $this->actingAs($admin)->get('/admin/payouts/'.$payout->id)->assertOk()->assertSee('Simulation Only');
        $this->post('/admin/payouts/'.$payout->id.'/process', $this->decision('pending'))->assertRedirect();
        $this->assertSame('processed', $payout->fresh()->status);
        $this->assertSame($admin->id, $payout->fresh()->processed_by);
        $this->postJson('/admin/payouts/'.$payout->id.'/process', $this->decision('pending'))->assertUnprocessable();
        $this->actingAs($payment->provider)->get('/provider/payouts/'.$payout->id)->assertOk()->assertSee('BDT 900.00')->assertSee('zero-fee policy');
        $this->get('/provider/payouts')->assertSee($payout->reference);
        $this->actingAs(User::factory()->create(['account_type' => 'provider']))->get('/provider/payouts/'.$payout->id)->assertForbidden();
        $this->get('/provider/payouts')->assertDontSee($payout->reference);
        $this->post('/admin/payouts/'.$payout->id.'/process', $this->decision('pending'))->assertForbidden();
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'payout_recorded', 'target_id' => $payout->id]);
    }

    public function test_open_refunds_and_disputes_hold_payout_and_cannot_spend_same_balance(): void
    {
        $payment = $this->paid();
        $admin = $this->admin();
        $payout = $payment->payout;
        $refund = $this->refund($payment);
        $this->actingAs($admin)->postJson('/admin/payouts/'.$payout->id.'/process', $this->decision('pending'))->assertUnprocessable();
        app(RefundService::class)->decide($admin, $refund->id, 'review', $this->decision('submitted'));
        app(RefundService::class)->decide($admin, $refund->id, 'reject', $this->decision('under_review'));
        app(DisputeService::class)->create($payment->customer, ['service_type' => 'assignment', 'service_id' => $payment->task_assignment_id, 'category' => 'quality', 'subject' => 'Settlement hold service concern', 'description' => 'Please review this service complaint before any simulated provider settlement is recorded.']);
        $this->postJson('/admin/payouts/'.$payout->id.'/process', $this->decision('pending'))->assertUnprocessable();
        $this->assertSame('pending', $payout->fresh()->status);
        $this->assertDatabaseCount('financial_ledger_entries', 2);
    }

    public function test_suspended_provider_and_incomplete_corrupted_work_cannot_be_settled(): void
    {
        $payment = $this->paid();
        $admin = $this->admin();
        $payment->provider->forceFill(['account_status' => 'suspended'])->save();
        $this->actingAs($admin)->postJson('/admin/payouts/'.$payment->payout->id.'/process', $this->decision('pending'))->assertUnprocessable();
        $payment->provider->forceFill(['account_status' => 'active'])->save();
        $payment->assignment->forceFill(['status' => 'in_progress'])->save();
        $this->postJson('/admin/payouts/'.$payment->payout->id.'/process', $this->decision('pending'))->assertUnprocessable();
        $this->assertDatabaseCount('financial_ledger_entries', 2);
    }
}
