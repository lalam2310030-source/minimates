<?php

namespace Tests\Feature\Payments;

use App\Features\AdminCommission\CommissionMetrics;
use App\Features\AdminCommission\FinanceConfigService;
use App\Features\AdminDisputes\AdminDisputeService;
use App\Features\AdminPayouts\PayoutService;
use App\Features\Disputes\DisputeService;
use App\Features\PaymentMethods\CashService;
use App\Features\Payments\PaymentService;
use App\Features\Payments\SimulatedPaymentProcessor;
use App\Features\ProviderCommission\CommissionPaymentService;
use App\Features\ProviderCommission\CommissionService;
use App\Features\Refunds\RefundService;
use App\Features\TaskProgress\TaskProgressService;
use App\Models\CommissionObligationHistory;
use App\Models\FinancialLedgerEntry;
use App\Models\ProviderCommissionObligation;
use App\Models\ProviderCommissionPayment;
use App\Models\TaskAssignment;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CommissionTest extends TestCase
{
    use FinanceFixtures, RefreshDatabase;

    private function completed(string $amount = '12000.00', int $bps = 1000, int $policy = 1): TaskAssignment
    {
        $a = $this->ready('completion_submitted', $amount);
        $a->acceptedBid->forceFill(['commission_bps' => $bps, 'commission_policy_id' => $policy])->save();
        $a->forceFill(['commission_bps' => $bps, 'commission_policy_id' => $policy])->save();

        return app(TaskProgressService::class)->perform($a->post->customer, $a->id, 'confirmCompletion', 2);
    }

    private function cash(): ProviderCommissionObligation
    {
        $a = $this->completed();
        $p = app(PaymentService::class)->initiate($a->post->customer, $a->id);
        $cash = app(CashService::class);
        $cash->arrange($p->customer, $p->id);
        foreach ([$p->customer, $p->provider] as $actor) {
            $cash->acknowledge($actor, $p->id, ['idempotency_key' => (string) Str::uuid(), 'position' => 'acknowledged']);
        }

        return $a->commissionObligation->fresh()->load('provider', 'payment');
    }

    private function initiate(ProviderCommissionObligation $o, string $method = 'digital'): ProviderCommissionPayment
    {
        return app(CommissionPaymentService::class)->initiate($o->provider, $o->id, $method, (string) Str::uuid());
    }

    private function blocked(callable $operation): void
    {
        try {
            $operation();
            $this->fail('Invalid commission operation accepted.');
        } catch (ValidationException $e) {
            $this->assertNotEmpty($e->errors());
        }
    }

    public function test_completed_agreement_creates_one_commission_obligation_without_changing_work_history(): void
    {
        $a = $this->completed();
        $before = $a->fresh()->getRawOriginal();
        $o = $a->commissionObligation;
        $this->assertSame('12000.00', $o->gross_amount);
        $this->assertSame('1200.00', $o->commission_amount);
        $this->assertSame('10800.00', $o->provider_net_entitlement);
        $this->assertSame('due', $o->status);
        $this->assertSame('awaiting_commission', $o->financial_status);
        CommissionService::refresh($a->id);
        $this->assertDatabaseCount('provider_commission_obligations', 1);
        $this->assertSame($before, $a->fresh()->getRawOriginal());
        $this->assertDatabaseCount('commission_obligation_history', 1);
        $this->actingAs($a->provider)->get('/provider/dashboard')->assertOk()->assertSee('Pay Commission')->assertSee('Work Completed')->assertSee('Commission Due');
        $this->actingAs($a->post->customer)->get('/customer/assignments/'.$a->id)->assertOk()->assertSee('Service work completed. Provider commission settlement pending.')->assertDontSee('100% Finished');
    }

    public function test_incomplete_work_cannot_create_or_pay_commission_and_unacknowledged_cash_is_not_payable(): void
    {
        $a = $this->ready('in_progress');
        $this->assertNull(CommissionService::refresh($a->id));
        $this->assertDatabaseCount('provider_commission_obligations', 0);
        $complete = $this->completed();
        $o = $complete->commissionObligation;
        $this->blocked(fn () => $this->initiate($o));
        $p = app(PaymentService::class)->initiate($complete->post->customer, $complete->id);
        app(CashService::class)->arrange($p->customer, $p->id);
        $this->blocked(fn () => $this->initiate($o->fresh()));
        $this->assertDatabaseCount('provider_commission_payments', 0);
    }

    public static function methods(): array
    {
        return [['digital'], ['card']];
    }

    #[DataProvider('methods')]
    public function test_initiation_failure_retry_success_and_receipt_are_separate(string $method): void
    {
        $o = $this->cash();
        $work = $o->assignment->getRawOriginal();
        $service = app(CommissionPaymentService::class);
        $attempt = $this->initiate($o, $method);
        $this->assertSame('pending', $attempt->status);
        $this->assertSame('payment_pending', $o->fresh()->status);
        $this->assertSame('awaiting_commission', $o->fresh()->financial_status);
        $this->assertDatabaseCount('commission_settlements', 0);
        $service->verify($o->provider, $o->id, $attempt->id, false);
        $this->assertSame('failed', $o->fresh()->status);
        $this->assertSame(120000, $o->fresh()->outstandingCents());
        $this->assertNull($o->fresh()->first_closed_at);
        $retry = $this->initiate($o, $method);
        $this->travel(1)->hours();
        $service->verify($o->provider, $o->id, $retry->id, true);
        $o->refresh();
        $this->assertSame('paid', $o->status);
        $this->assertSame('provider_simulation', $o->settlement_mechanism);
        $this->assertSame('1200.00', $o->amount_settled);
        $this->assertSame('financially_closed', $o->financial_status);
        $this->assertNotNull($o->first_closed_at);
        $this->assertSame($work, $o->assignment->fresh()->getRawOriginal());
        $this->assertDatabaseCount('commission_settlements', 1);
        $this->assertDatabaseCount('provider_payouts', 0);
        $this->assertDatabaseHas('financial_ledger_entries', ['payment_id' => $o->payment_id, 'account_type' => 'simulated_cash', 'entry_type' => 'debit', 'amount' => '1200.00']);
        $this->assertSame(120000, CommissionMetrics::read()['provider_received']);
        $this->assertSame(0, CommissionMetrics::read()['outstanding']);
        $this->actingAs($o->provider)->get('/provider/commissions/'.$o->id.'/receipt')->assertOk()->assertSee('Commission Paid')->assertSee('Simulated')->assertSee($retry->reference)->assertSee('100% Finished');
        $this->actingAs($o->customer)->get('/customer/assignments/'.$o->task_assignment_id)->assertSee('100% Finished')->assertSee('Work status: Completed');
        $this->travelBack();
    }

    public function test_provider_checkout_has_only_digital_and_card_and_keeps_four_customer_methods(): void
    {
        $o = $this->cash();
        $page = $this->actingAs($o->provider)->get('/provider/commissions/'.$o->id.'/checkout')->assertOk();
        $this->assertSame(2, substr_count($page->getContent(), 'type="radio" name="method"'));
        $page->assertSee('value="digital"', false)->assertSee('value="card"', false)->assertDontSee('value="cash"', false)->assertDontSee('value="minipay"', false);
        foreach (['card_number', 'cvv', 'pin', 'otp', 'expiration'] as $field) {
            $page->assertDontSee('name="'.$field.'"', false);
        }
        foreach (['cash', 'minipay', 'bank'] as $method) {
            $this->postJson('/provider/commissions/'.$o->id.'/initiate', ['confirmed' => '1', 'method' => $method, 'idempotency_key' => (string) Str::uuid()])->assertUnprocessable();
            $this->blocked(fn () => $this->initiate($o, $method));
        }
        $a = $this->completed();
        $p = app(PaymentService::class)->initiate($a->post->customer, $a->id);
        $customer = $this->actingAs($p->customer)->get('/payments/'.$p->id)->assertOk();
        $this->assertSame(4, substr_count($customer->getContent(), 'type="radio" name="method"'));
    }

    public function test_only_the_processor_result_can_authorize_a_successful_settlement(): void
    {
        $o = $this->cash();
        $attempt = $this->initiate($o);
        $this->mock(SimulatedPaymentProcessor::class)->shouldReceive('outcome')->once()->with(true)->andReturn('failed');
        app(CommissionPaymentService::class)->verify($o->provider, $o->id, $attempt->id, true);
        $this->assertSame('failed', $attempt->fresh()->status);
        $this->assertSame('failed', $o->fresh()->status);
        $this->assertSame('awaiting_commission', $o->fresh()->financial_status);
        $this->assertSame(120000, $o->fresh()->outstandingCents());
        $this->assertDatabaseCount('commission_settlements', 0);
        $this->assertSame(0, FinancialLedgerEntry::whereNotNull('commission_settlement_id')->count());
    }

    public function test_idempotency_and_success_uniqueness_prevent_duplicate_settlement(): void
    {
        $o = $this->cash();
        $service = app(CommissionPaymentService::class);
        $key = (string) Str::uuid();
        $first = $service->initiate($o->provider, $o->id, 'digital', $key);
        $this->assertSame($first->id, $service->initiate($o->provider, $o->id, 'digital', strtoupper($key))->id);
        $this->blocked(fn () => $service->initiate($o->provider, $o->id, 'card', $key));
        $this->blocked(fn () => $this->initiate($o));
        $service->verify($o->provider, $o->id, $first->id, true);
        $before = FinancialLedgerEntry::whereNotNull('commission_settlement_id')->count();
        $this->assertSame($first->id, $service->verify($o->provider, $o->id, $first->id, true)->id);
        $this->blocked(fn () => $service->verify($o->provider, $o->id, $first->id, false));
        $this->blocked(fn () => $this->initiate($o));
        $this->assertDatabaseCount('commission_settlements', 1);
        $this->assertSame($before, FinancialLedgerEntry::whereNotNull('commission_settlement_id')->count());
    }

    public static function customerElectronicMethods(): array
    {
        return [['digital'], ['card'], ['minipay']];
    }

    #[DataProvider('customerElectronicMethods')]
    public function test_existing_electronic_withholding_is_never_charged_again(string $method): void
    {
        $a = $this->completed();
        $work = $a->getRawOriginal();
        $p = app(PaymentService::class)->initiate($a->post->customer, $a->id);
        app(PaymentService::class)->attempt($p->customer, $p->id, (string) Str::uuid(), true, $method);
        $o = $a->commissionObligation->fresh();
        $this->assertSame('paid', $o->status);
        $this->assertSame('withholding', $o->settlement_mechanism);
        $this->assertSame('open', $o->financial_status);
        $this->blocked(fn () => $this->initiate($o));
        $this->assertDatabaseCount('provider_commission_payments', 0);
        $this->assertDatabaseCount('commission_settlements', 0);
        $this->assertSame('10800.00', $p->payout->payout_amount);
        app(PayoutService::class)->process($this->admin(), $p->payout->id, $this->decision('pending'));
        $this->assertSame('financially_closed', $o->fresh()->financial_status);
        $this->assertSame($work, $a->fresh()->getRawOriginal());
        $this->assertSame(120000, CommissionMetrics::read()['withheld']);
        $this->assertSame(0, CommissionMetrics::read()['provider_received']);
    }

    public function test_commission_policy_changes_do_not_reprice_existing_obligations(): void
    {
        $o = $this->cash();
        app(FinanceConfigService::class)->commission($this->admin(), ['rate' => '25.00', 'expected_version' => 1, 'reason' => 'Change only future proposal rates, preserving agreed commission.']);
        $attempt = $this->initiate($o);
        $this->assertSame('1200.00', $attempt->amount);
        $this->assertSame(1000, $o->fresh()->commission_bps);
        $this->assertSame('1200.00', $o->fresh()->commission_amount);
    }

    public function test_authoritative_amount_and_unknown_credentials_cannot_be_overridden_or_flashed(): void
    {
        $o = $this->cash();
        $this->actingAs($o->provider)->post('/provider/commissions/'.$o->id.'/initiate', ['method' => 'digital', 'confirmed' => '1', 'idempotency_key' => (string) Str::uuid(), 'amount' => '0.01', 'status' => 'paid', 'commission_bps' => 0])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('1200.00', ProviderCommissionPayment::sole()->amount);
        $this->assertSame('payment_pending', $o->fresh()->status);
        $this->post('/provider/commissions/'.$o->id.'/initiate', ['method' => 'bad', 'confirmed' => '1', 'idempotency_key' => 'bad', 'card_number' => 'DO-NOT-STORE', 'cvv' => 'DO-NOT-STORE'])->assertSessionHasErrors('method')->assertSessionMissing('_old_input.card_number')->assertSessionMissing('_old_input.cvv');
    }

    public function test_provider_customer_admin_and_attempt_ownership_are_enforced(): void
    {
        $o = $this->cash();
        $attempt = $this->initiate($o);
        $other = User::factory()->create(['account_type' => 'provider']);
        foreach ([$other, $o->customer, $this->admin()] as $actor) {
            $this->actingAs($actor)->get('/provider/commissions/'.$o->id)->assertForbidden();
            $this->post('/provider/commissions/'.$o->id.'/initiate', ['method' => 'card', 'confirmed' => '1', 'idempotency_key' => (string) Str::uuid()])->assertForbidden();
            $this->post('/provider/commissions/'.$o->id.'/attempts/'.$attempt->id.'/simulate-success', ['confirmed' => '1'])->assertForbidden();
        }
        $this->actingAs($o->provider);
        foreach (['/admin/commissions', '/admin/commissions/'.$o->id, '/admin/commission-wallet', '/admin/unsettled-assignments'] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->patch('/admin/commission', [])->assertForbidden();
        $another = $this->cash();
        $anotherAttempt = $this->initiate($another);
        $this->get('/provider/commissions/'.$o->id.'/attempts/'.$anotherAttempt->id)->assertNotFound();
        $this->post('/provider/commissions/'.$o->id.'/attempts/'.$anotherAttempt->id.'/simulate-success', ['confirmed' => '1'])->assertNotFound();
    }

    public function test_suspension_csrf_and_non_get_mutations_remain_enforced(): void
    {
        $o = $this->cash();
        $a = $this->initiate($o);
        $this->actingAs($o->provider);
        $this->app->instance('env', 'local');
        $this->post('/provider/commissions/'.$o->id.'/initiate', [])->assertStatus(419);
        $this->post('/provider/commissions/'.$o->id.'/attempts/'.$a->id.'/simulate-success', [])->assertStatus(419);
        $this->get('/provider/commissions/'.$o->id.'/attempts/'.$a->id.'/simulate-success')->assertStatus(405);
        $o->provider->forceFill(['account_status' => 'suspended'])->save();
        $this->get('/provider/commissions/'.$o->id)->assertRedirect(route('login'));
        $this->assertDatabaseCount('commission_settlements', 0);
    }

    public function test_open_case_holds_payment_and_reopens_closure_without_erasing_settlement(): void
    {
        $o = $this->cash();
        $attempt = $this->initiate($o);
        app(CommissionPaymentService::class)->verify($o->provider, $o->id, $attempt->id, true);
        $closed = $o->fresh()->first_closed_at->toIso8601String();
        $work = $o->assignment->getRawOriginal();
        $transaction = $attempt->fresh()->getRawOriginal();
        $this->travel(1)->hours();
        $case = app(DisputeService::class)->create($o->customer, ['service_type' => 'assignment', 'service_id' => $o->task_assignment_id, 'category' => 'quality', 'subject' => 'Review after commission settlement', 'description' => 'Please review a service concern without erasing the earlier commission payment.']);
        $this->assertSame('paid', $o->fresh()->status);
        $this->assertSame('reconciliation_required', $o->fresh()->financial_status);
        $this->assertSame($closed, $o->fresh()->first_closed_at->toIso8601String());
        $this->assertNotNull($o->fresh()->last_reopened_at);
        $this->assertSame($transaction, $attempt->fresh()->getRawOriginal());
        $admin = $this->admin();
        $this->travel(2)->hours();
        foreach (['review', 'decision-pending', 'resolve'] as $action) {
            app(AdminDisputeService::class)->act($admin, $case->id, $action, ['expected_version' => $case->fresh()->version, 'outcome' => 'explanation', 'reason' => 'The recorded explanation resolves the service concern without financial adjustment.']);
        }
        $this->assertSame('financially_closed', $o->fresh()->financial_status);
        $this->assertSame($closed, $o->fresh()->first_closed_at->toIso8601String());
        $this->assertSame($work, $o->assignment->fresh()->getRawOriginal());
        $this->assertGreaterThan(2, $o->history()->count());
        $this->travelBack();
    }

    public function test_unresolved_refund_cancels_unverified_attempt_and_adjusts_only_remaining_due(): void
    {
        $o = $this->cash();
        $attempt = $this->initiate($o);
        $refund = $this->refund($o->payment, '1200.00');
        $this->assertSame('cancelled', $attempt->fresh()->status);
        $this->assertSame('on_hold', $o->fresh()->status);
        $this->blocked(fn () => app(CommissionPaymentService::class)->verify($o->provider, $o->id, $attempt->id, true));
        $admin = $this->approve($refund);
        app(CashService::class)->reconcile($admin, $o->payment_id, $this->decision('approved'), $refund->id);
        app(RefundService::class)->decide($admin, $refund->id, 'process', $this->decision('approved'));
        $this->assertSame('120.00', $o->fresh()->commission_reversed);
        $retry = $this->initiate($o);
        $this->assertSame('1080.00', $retry->amount);
        app(CommissionPaymentService::class)->verify($o->provider, $o->id, $retry->id, true);
        $this->assertSame('financially_closed', $o->fresh()->financial_status);
        $this->assertSame('1080.00', $o->fresh()->amount_settled);
        $this->assertSame(12000, CommissionMetrics::read()['reversed']);
        $this->blocked(fn () => $this->refund($o->payment->fresh()));
    }

    public function test_financial_referral_keeps_cash_commission_on_hold_until_an_audited_refund_decision(): void
    {
        $o = $this->cash();
        $admin = $this->admin();
        $case = app(DisputeService::class)->create($o->customer, ['service_type' => 'assignment', 'service_id' => $o->task_assignment_id, 'category' => 'quality', 'subject' => 'Financial review needed', 'description' => 'Investigate the financial consequences before settling this service.']);
        foreach (['review', 'decision-pending', 'resolve'] as $action) {
            app(AdminDisputeService::class)->act($admin, $case->id, $action, ['expected_version' => $case->fresh()->version, 'outcome' => 'manual_financial_review', 'reason' => 'Refer the financial consequences for a separate authorized refund decision.']);
        }
        $this->assertSame('on_hold', $o->fresh()->status);
        $this->assertSame('reconciliation_required', $o->fresh()->financial_status);
        $this->blocked(fn () => $this->initiate($o));
        $this->blocked(fn () => app(CashService::class)->settle($admin, $o->payment_id, $this->decision('cash_acknowledged')));
        $refund = $this->refund($o->payment, '100.00', ['dispute_id' => $case->id]);
        app(RefundService::class)->decide($admin, $refund->id, 'review', $this->decision('submitted'));
        app(RefundService::class)->decide($admin, $refund->id, 'reject', $this->decision('under_review'));
        $this->assertSame('due', $o->fresh()->status);
        $this->assertSame('1200.00', $o->fresh()->commission_amount);
        $this->assertDatabaseCount('commission_settlements', 0);
        $this->assertNotNull($this->initiate($o)->id);
    }

    public function test_financial_referral_holds_withheld_commission_payout_until_linked_refund_is_processed(): void
    {
        $a = $this->completed();
        $payment = app(PaymentService::class)->initiate($a->post->customer, $a->id);
        app(PaymentService::class)->attempt($payment->customer, $payment->id, (string) Str::uuid(), true, 'card');
        $admin = $this->admin();
        $case = app(DisputeService::class)->create($payment->customer, ['service_type' => 'assignment', 'service_id' => $a->id, 'category' => 'quality', 'subject' => 'Review withheld fee', 'description' => 'Review the collected payment before releasing the provider payout.']);
        foreach (['review', 'decision-pending', 'resolve'] as $action) {
            app(AdminDisputeService::class)->act($admin, $case->id, $action, ['expected_version' => $case->fresh()->version, 'outcome' => 'manual_financial_review', 'reason' => 'A separate financial decision is still needed after the service investigation.']);
        }
        $o = $a->commissionObligation->fresh();
        $this->assertSame('paid', $o->status);
        $this->assertSame('reconciliation_required', $o->financial_status);
        $this->blocked(fn () => app(PayoutService::class)->process($admin, $payment->payout->id, $this->decision('pending')));
        $refund = $this->refund($payment, '1200.00', ['dispute_id' => $case->id]);
        $this->approve($refund, $admin);
        app(RefundService::class)->decide($admin, $refund->id, 'process', $this->decision('approved'));
        $this->assertSame('open', $o->fresh()->financial_status);
        app(PayoutService::class)->process($admin, $payment->payout->id, $this->decision('pending'));
        $this->assertSame('financially_closed', $o->fresh()->financial_status);
        $this->assertSame('1080.00', $o->fresh()->amount_settled);
        $this->assertDatabaseCount('provider_commission_payments', 0);
    }

    public function test_existing_admin_simulation_cancels_pending_provider_charge_and_is_not_collected_twice(): void
    {
        $o = $this->cash();
        $attempt = $this->initiate($o);
        app(CashService::class)->settle($this->admin(), $o->payment_id, $this->decision('cash_acknowledged'));
        $this->assertSame('paid', $o->fresh()->status);
        $this->assertSame('admin_simulation', $o->fresh()->settlement_mechanism);
        $this->assertSame('cancelled', $attempt->fresh()->status);
        $this->blocked(fn () => app(CommissionPaymentService::class)->verify($o->provider, $o->id, $attempt->id, true));
        $this->assertDatabaseCount('commission_settlements', 1);
    }

    public function test_ledger_or_financial_history_failure_rolls_back_all_success_state(): void
    {
        $o = $this->cash();
        $attempt = $this->initiate($o);
        FinancialLedgerEntry::creating(fn () => throw new \RuntimeException('Ledger unavailable'));
        try {
            app(CommissionPaymentService::class)->verify($o->provider, $o->id, $attempt->id, true);
            $this->fail('Settlement committed without ledger.');
        } catch (\RuntimeException $e) {
            $this->assertSame('Ledger unavailable', $e->getMessage());
        } finally {
            FinancialLedgerEntry::flushEventListeners();
        }
        $this->assertSame('pending', $attempt->fresh()->status);
        $this->assertDatabaseCount('commission_settlements', 0);
        CommissionObligationHistory::creating(fn () => throw new \RuntimeException('History unavailable'));
        try {
            app(CommissionPaymentService::class)->verify($o->provider, $o->id, $attempt->id, true);
            $this->fail('Settlement committed without history.');
        } catch (\RuntimeException $e) {
            $this->assertSame('History unavailable', $e->getMessage());
        } finally {
            CommissionObligationHistory::flushEventListeners();
        }
        $this->assertSame('pending', $attempt->fresh()->status);
        $this->assertDatabaseCount('commission_settlements', 0);
        $this->assertNull($o->fresh()->first_closed_at);
    }

    public function test_admin_wallet_aggregates_only_backed_simulation_and_closed_assignments(): void
    {
        $o = $this->cash();
        $a = $this->initiate($o, 'card');
        $before = CommissionMetrics::read();
        $this->assertSame(120000, $before['outstanding']);
        $this->assertSame(120000, $before['pending']);
        $this->assertSame(0, $before['provider_received']);
        app(CommissionPaymentService::class)->verify($o->provider, $o->id, $a->id, true);
        $this->actingAs($this->admin())->get('/admin/commission-wallet')->assertOk()->assertSee('BDT 1,200.00')->assertSee('Live processing is unavailable');
        $this->get('/admin/commissions?status=paid')->assertOk()->assertSee($o->reference);
        $this->get('/admin/commissions/'.$o->id)->assertOk()->assertSee($a->reference)->assertSee('financially_closed');
        $this->get('/admin/unsettled-assignments')->assertDontSee($o->reference);
        $this->getJson('/admin/commissions?financial_status=bad')->assertUnprocessable();
    }

    public function test_agreed_zero_fee_is_not_invented_and_backfill_sync_is_idempotent(): void
    {
        $a = $this->ready('completed');
        $o = $a->commissionObligation;
        $this->assertSame('0.00', $o->commission_amount);
        $this->assertSame('not_due', $o->status);
        $this->assertNull($o->settled_at);
        $this->artisan('commissions:sync')->assertSuccessful();
        $this->artisan('commissions:sync')->assertSuccessful();
        $this->assertDatabaseCount('provider_commission_obligations', 1);
        $this->assertDatabaseCount('commission_obligation_history', 1);
        $this->assertDatabaseCount('commission_settlements', 0);
    }

    public function test_commission_attempt_and_agreed_snapshot_history_cannot_be_rewritten(): void
    {
        $o = $this->cash();
        $a = $this->initiate($o);
        app(CommissionPaymentService::class)->verify($o->provider, $o->id, $a->id, false);
        try {
            $a->fresh()->forceFill(['status' => 'succeeded'])->save();
            $this->fail('Final history mutated.');
        } catch (\LogicException $e) {
            $this->assertStringContainsString('immutable', $e->getMessage());
        }
        $this->expectException(\LogicException::class);
        $o->fresh()->forceFill(['commission_amount' => '0.01'])->save();
    }

    public function test_database_rejects_wrong_provider_and_lossy_rollback_is_disabled(): void
    {
        $o = $this->cash();
        try {
            DB::table('provider_commission_payments')->insert(['obligation_id' => $o->id, 'provider_id' => User::factory()->create(['account_type' => 'provider'])->id, 'reference' => 'SIM-BAD-OWNER', 'idempotency_key' => (string) Str::uuid(), 'method' => 'digital', 'amount' => '1200.00']);
            $this->fail('Wrong provider passed composite FK.');
        } catch (QueryException $e) {
            $this->assertNotEmpty($e->getMessage());
        }
        $migration = require database_path('migrations/2026_12_03_000006_create_provider_commission_settlement.php');
        $this->expectException(\RuntimeException::class);
        $migration->down();
    }

    public function test_penny_rounding_and_zero_provider_net_are_consistent(): void
    {
        $a = $this->completed('0.29');
        $this->assertSame('0.03', $a->commissionObligation->commission_amount);
        $this->assertSame('0.26', $a->commissionObligation->provider_net_entitlement);
        app(FinanceConfigService::class)->commission($this->admin(), ['rate' => '100.00', 'expected_version' => 1, 'reason' => 'Exercise the documented maximum demonstration rate on a new agreement.']);
        $allFee = $this->completed('1.00', 10000, 2);
        $p = app(PaymentService::class)->initiate($allFee->post->customer, $allFee->id);
        app(PaymentService::class)->attempt($p->customer, $p->id, (string) Str::uuid(), true, 'digital');
        $o = $allFee->commissionObligation->fresh();
        $this->assertSame('paid', $o->status);
        $this->assertSame('financially_closed', $o->financial_status);
        $this->assertSame('0.00', $p->payout->payout_amount);
        $this->assertSame('cancelled', $p->payout->status);
    }

    public function test_pending_dispute_prevents_provider_initiation_and_forged_closure_fields(): void
    {
        $o = $this->cash();
        app(DisputeService::class)->create($o->customer, ['service_type' => 'assignment', 'service_id' => $o->task_assignment_id, 'category' => 'quality', 'subject' => 'A blocking service case', 'description' => 'Review this service before recording any separate provider commission payment.']);
        $this->assertSame('on_hold', $o->fresh()->status);
        $this->blocked(fn () => $this->initiate($o));
        $this->actingAs($o->provider)->postJson('/provider/commissions/'.$o->id.'/initiate', ['method' => 'digital', 'confirmed' => '1', 'idempotency_key' => (string) Str::uuid(), 'status' => 'paid', 'financial_status' => 'financially_closed', 'amount_settled' => '1200.00'])->assertUnprocessable();
        $this->assertSame('reconciliation_required', $o->fresh()->financial_status);
        $this->assertSame('0.00', $o->fresh()->amount_settled);
        $this->assertDatabaseCount('commission_settlements', 0);
        $this->assertDatabaseCount('provider_commission_payments', 0);
    }

    public function test_refund_reversal_of_withholding_is_traceable_and_does_not_become_a_new_charge(): void
    {
        $a = $this->completed();
        $p = app(PaymentService::class)->initiate($a->post->customer, $a->id);
        app(PaymentService::class)->attempt($p->customer, $p->id, (string) Str::uuid(), true, 'card');
        $o = $a->commissionObligation->fresh();
        $settledAt = $o->settled_at->toIso8601String();
        $r = $this->refund($p, '1200.00');
        $admin = $this->approve($r);
        app(RefundService::class)->decide($admin, $r->id, 'process', $this->decision('approved'));
        $this->assertSame('120.00', $o->fresh()->commission_reversed);
        $this->assertSame('1080.00', $o->fresh()->amount_settled);
        $this->assertSame('paid', $o->fresh()->status);
        $this->assertSame($settledAt, $o->fresh()->settled_at->toIso8601String());
        $this->blocked(fn () => $this->initiate($o));
        $this->assertDatabaseHas('financial_ledger_entries', ['refund_transaction_id' => $r->fresh()->transaction->id, 'account_type' => 'commission_income', 'entry_type' => 'debit', 'amount' => '120.00']);
        $this->assertGreaterThan(3, $o->history()->count());
    }

    public function test_cross_obligation_key_reuse_and_missing_settlement_evidence_are_rejected(): void
    {
        $first = $this->cash();
        $second = $this->cash();
        $service = app(CommissionPaymentService::class);
        $key = (string) Str::uuid();
        $service->initiate($first->provider, $first->id, 'digital', $key);
        $this->blocked(fn () => $service->initiate($second->provider, $second->id, 'digital', $key));
        // A bare legacy-shaped row is not evidence of a verified/admin-audited receipt.
        DB::table('commission_settlements')->insert(['payment_id' => $second->payment_id, 'reference' => 'SIM-UNSUPPORTED-ROW', 'amount' => '1200.00', 'admin_id' => $this->admin()->id, 'reason' => 'No paired journal or supporting audit exists for this row.']);
        CommissionService::refresh($second->task_assignment_id);
        $this->assertSame('on_hold', $second->fresh()->status);
        $this->assertSame('0.00', $second->fresh()->amount_settled);
        $this->assertNull($second->fresh()->first_closed_at);
        $this->blocked(fn () => $this->initiate($second));
    }
}
