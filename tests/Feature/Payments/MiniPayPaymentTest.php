<?php

namespace Tests\Feature\Payments;

use App\Features\AdminCommission\FinanceConfigService;
use App\Features\AdminFinancialAnalytics\FinancialAnalytics;
use App\Features\AdminPayouts\PayoutService;
use App\Features\BidAcceptance\BidAcceptanceService;
use App\Features\PaymentMethods\CashService;
use App\Features\Payments\Money;
use App\Features\Payments\PaymentService;
use App\Features\Payments\SettlementMath;
use App\Features\ProviderBidding\BidService;
use App\Features\Refunds\RefundService;
use App\Features\TaskProgress\TaskProgressService;
use App\Models\AdminAuditLog;
use App\Models\CommissionSettlement;
use App\Models\FinancialLedgerEntry;
use App\Models\Payment;
use App\Models\PaymentOffer;
use App\Models\PaymentOfferRedemption;
use App\Models\PlatformCommissionSetting;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MiniPayPaymentTest extends TestCase
{
    use FinanceFixtures, RefreshDatabase;

    private function obligation(string $amount = '12000.00', ?User $customer = null, int $rate = 1000, int $policyId = 1): Payment
    {
        $a = $this->ready('completion_submitted', $amount);
        $a->acceptedBid->forceFill(['amount' => $amount, 'commission_bps' => $rate, 'commission_policy_id' => $policyId])->save();
        $a->forceFill(['commission_bps' => $rate, 'commission_policy_id' => $policyId])->save();
        if ($customer) {
            $a->post->forceFill(['customer_id' => $customer->id])->save();
        }
        app(TaskProgressService::class)->perform($a->fresh()->post->customer, $a->id, 'confirmCompletion', 2);

        return app(PaymentService::class)->initiate($a->fresh()->post->customer, $a->id);
    }

    private function offer(array $extra = []): PaymentOffer
    {
        $offer = new PaymentOffer;
        $offer->forceFill(array_replace(['title' => 'MiniPay five percent', 'code' => 'MINIPAY5', 'eligible_method' => 'minipay', 'discount_type' => 'percentage', 'discount_value' => '5.00', 'maximum_discount' => '1000.00', 'minimum_order' => '100.00', 'starts_at' => now()->subHour(), 'ends_at' => now()->addDay(), 'usage_limit' => 10, 'per_customer_limit' => 1, 'status' => 'active', 'funding_source' => 'platform', 'created_by' => $this->admin()->id], $extra))->save();

        return $offer;
    }

    private function charge(Payment $payment, string $method = 'minipay', ?string $code = null, bool $success = true): void
    {
        app(PaymentService::class)->attempt($payment->customer, $payment->id, (string) Str::uuid(), $success, $method, $code);
    }

    private function blocked(callable $operation): void
    {
        try {
            $operation();
            $this->fail('Unsafe financial operation was accepted.');
        } catch (ValidationException $e) {
            $this->assertNotEmpty($e->errors());
        }
    }

    private function position(string $position = 'acknowledged'): array
    {
        return ['idempotency_key' => (string) Str::uuid(), 'position' => $position, 'confirmed' => '1'];
    }

    private function journalBalances(): void
    {
        foreach (FinancialLedgerEntry::all()->groupBy('operation_reference') as $entries) {
            $this->assertSame($entries->where('entry_type', 'debit')->sum(fn ($e) => Money::cents($e->amount)), $entries->where('entry_type', 'credit')->sum(fn ($e) => Money::cents($e->amount)));
        }
    }

    public function test_pay_now_follows_completion_and_receipt_replaces_paid_action(): void
    {
        foreach (['selected', 'acknowledged', 'in_progress', 'completion_submitted', 'completed'] as $state) {
            $a = $this->ready($state);
            $response = $this->actingAs($a->post->customer)->get(route('customer.assignments.show', $a->id))->assertOk();
            $state === 'completed' ? $response->assertSee('Pay Now') : $response->assertDontSee('Pay Now');
        }
        $p = $this->obligation();
        $this->actingAs($p->customer)->get(route('bidding-posts.show', $p->assignment->post_id))->assertOk()->assertSee('Pay Now');
        $this->get(route('customer.bids.selection', $p->assignment->post_id))->assertOk()->assertSee('Pay Now');
        $this->charge($p);
        $this->get(route('customer.assignments.show', $p->task_assignment_id))->assertSee('View Receipt')->assertDontSee('Pay Now');
    }

    public function test_checkout_renders_exactly_four_methods_and_server_preview(): void
    {
        $p = $this->obligation();
        $this->offer();
        $response = $this->actingAs($p->customer)->get(route('payments.show', $p->id).'?method=minipay&promo_code=MINIPAY5')->assertOk();
        foreach (['Cash', 'Digital Payment', 'Card', 'MiniPay', 'BDT 600.00', 'BDT 11,400.00'] as $label) {
            $response->assertSee($label);
        }
        $this->assertSame(4, substr_count($response->getContent(), 'type="radio" name="method"'));
        foreach (['name="card_number"', 'name="cvv"', 'name="pin"', 'name="otp"'] as $field) {
            $response->assertDontSee($field, false);
        }
        $this->getJson(route('payments.show', $p->id).'?method=bank')->assertUnprocessable();
        $this->get(route('payments.show', $p->id).'?method=cash&promo_code=MINIPAY5')->assertSee('This offer is unavailable');
    }

    public static function electronicMethods(): array
    {
        return [['digital'], ['card'], ['minipay']];
    }

    #[DataProvider('electronicMethods')]
    public function test_electronic_method_failure_retry_and_net_payout(string $method): void
    {
        $p = $this->obligation();
        $this->charge($p, $method, null, false);
        $this->assertSame('failed', $p->fresh()->status);
        $this->assertDatabaseCount('financial_ledger_entries', 0);
        $this->charge($p, $method);
        $p->refresh();
        $this->assertSame($method, $p->payment_method);
        $this->assertSame('1200.00', $p->commission_amount);
        $this->assertSame('10800.00', $p->payout->payout_amount);
        $this->assertSame($method, $p->transactions()->latest('id')->first()->payment_method);
        $this->blocked(fn () => $this->charge($p, $method === 'card' ? 'digital' : 'card'));
        app(PayoutService::class)->process($this->admin(), $p->payout->id, $this->decision('pending'));
        $this->assertSame(120000, FinancialAnalytics::metrics()['cash_balance']);
        $this->journalBalances();
    }

    public function test_minipay_offer_preserves_provider_entitlement_and_records_subsidy(): void
    {
        $p = $this->obligation();
        $offer = $this->offer();
        $this->charge($p, 'minipay', 'minipay5', false);
        $this->assertDatabaseCount('payment_offer_redemptions', 0);
        $key = (string) Str::uuid();
        $service = app(PaymentService::class);
        $attempt = $service->attempt($p->customer, $p->id, $key, true, 'minipay', 'minipay5');
        $this->assertSame($attempt->id, $service->attempt($p->customer, $p->id, strtoupper($key), true, 'minipay', 'MINIPAY5')->id);
        $this->blocked(fn () => $service->attempt($p->customer, $p->id, $key, true, 'card', 'MINIPAY5'));
        $p->refresh();
        $this->assertSame('11400.00', $p->customer_payable_amount);
        $this->assertSame('600.00', $p->customer_discount_amount);
        $this->assertSame('10800.00', $p->provider_net_entitlement);
        $this->assertSame('10800.00', $p->payout->payout_amount);
        $this->assertSame($offer->id, $p->applied_offer_id);
        $this->assertDatabaseCount('payment_offer_redemptions', 1);
        $this->assertSame(60000, FinancialAnalytics::metrics()['promotion_cost']);
        $this->journalBalances();
    }

    public function test_fixed_offer_caps_discount_to_positive_payable(): void
    {
        $p = $this->obligation('100.00');
        $this->offer(['discount_type' => 'fixed', 'discount_value' => '200.00', 'maximum_discount' => '200.00', 'minimum_order' => '0.00']);
        $this->charge($p, 'minipay', 'MINIPAY5');
        $this->assertSame('0.01', $p->fresh()->customer_payable_amount);
        $this->assertSame('90.00', $p->fresh()->payout->payout_amount);
        $this->journalBalances();
    }

    public static function unavailableOffers(): array
    {
        return ['expired' => [['ends_at' => 'past']], 'future' => [['starts_at' => 'future']], 'inactive' => [['status' => 'inactive']], 'wrong method' => [['eligible_method' => 'card']], 'minimum' => [['minimum_order' => '13000.00']]];
    }

    #[DataProvider('unavailableOffers')]
    public function test_offer_rejects_invalid_eligibility_without_charging(array $extra): void
    {
        if (($extra['ends_at'] ?? '') === 'past') {
            $extra['starts_at'] = now()->subDays(2);
            $extra['ends_at'] = now()->subDay();
        }
        if (($extra['starts_at'] ?? '') === 'future') {
            $extra['starts_at'] = now()->addDay();
            $extra['ends_at'] = now()->addDays(2);
        }
        $p = $this->obligation();
        $this->offer($extra);
        $this->blocked(fn () => $this->charge($p, 'minipay', 'MINIPAY5'));
        $this->assertDatabaseCount('payment_transactions', 0);
        $this->assertDatabaseCount('payment_offer_redemptions', 0);
    }

    public function test_offer_global_customer_and_first_payment_limits_are_enforced(): void
    {
        $p = $this->obligation();
        $offer = $this->offer(['usage_limit' => 2, 'first_payment_only' => true]);
        $this->charge($p, 'minipay', 'MINIPAY5');
        $second = $this->obligation('12000.00', $p->customer);
        $this->blocked(fn () => $this->charge($second, 'minipay', 'MINIPAY5'));
        $other = $this->obligation();
        $this->charge($other, 'minipay', 'MINIPAY5');
        $third = $this->obligation();
        $this->blocked(fn () => $this->charge($third, 'minipay', 'MINIPAY5'));
        $this->assertSame(2, PaymentOfferRedemption::where('offer_id', $offer->id)->count());
    }

    public function test_offer_maximum_and_forged_amounts_do_not_override_server_quote(): void
    {
        $p = $this->obligation();
        $this->offer(['maximum_discount' => '100.00']);
        $this->actingAs($p->customer)->post(route('payments.simulate-success', $p->id), ['idempotency_key' => (string) Str::uuid(), 'payment_method' => 'minipay', 'promo_code' => 'MINIPAY5', 'confirmed' => '1', 'discount_amount' => '12000.00', 'amount' => '0.01', 'commission_bps' => 0])->assertRedirect();
        $this->assertSame('11900.00', $p->fresh()->customer_payable_amount);
        $this->assertSame('1200.00', $p->fresh()->commission_amount);
    }

    public function test_cash_requires_independent_parties_and_never_creates_payout(): void
    {
        $p = $this->obligation();
        $cash = app(CashService::class);
        $cash->arrange($p->customer, $p->id);
        $cash->arrange($p->customer, $p->id);
        $this->assertSame('pending_cash_confirmation', $p->fresh()->status);
        $this->assertNull($p->fresh()->paid_at);
        $this->blocked(fn () => $this->charge($p, 'digital'));
        $position = $this->position();
        $cash->acknowledge($p->customer, $p->id, $position);
        $cash->acknowledge($p->customer, $p->id, $position);
        $this->assertSame('pending_cash_confirmation', $p->fresh()->status);
        $this->blocked(fn () => $cash->acknowledge($p->customer, $p->id, $this->position()));
        $cash->acknowledge($p->provider, $p->id, $this->position());
        $p->refresh();
        $this->assertSame('cash_acknowledged', $p->status);
        $this->assertNull($p->payout);
        $this->assertDatabaseCount('payment_transactions', 1);
        $this->assertDatabaseCount('cash_payment_confirmations', 2);
        $stats = FinancialAnalytics::metrics();
        $this->assertSame(0, $stats['collected']);
        $this->assertSame(0, $stats['cash_balance']);
        $this->assertSame(120000, $stats['commission_receivable']);
        $this->assertDatabaseMissing('financial_ledger_entries', ['account_type' => 'simulated_cash']);
        $this->journalBalances();
    }

    public function test_cash_conflict_requires_audited_reconciliation_and_preserves_statements(): void
    {
        $p = $this->obligation();
        $cash = app(CashService::class);
        $cash->arrange($p->customer, $p->id);
        $cash->acknowledge($p->customer, $p->id, $this->position());
        $cash->acknowledge($p->provider, $p->id, $this->position('disputed'));
        $this->assertSame('pending_cash_confirmation', $p->fresh()->status);
        $cash->reconcile($this->admin(), $p->id, $this->decision('pending_cash_confirmation'));
        $this->assertSame('cash_acknowledged', $p->fresh()->status);
        $this->assertDatabaseHas('cash_payment_confirmations', ['payment_id' => $p->id, 'party' => 'provider', 'position' => 'disputed']);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'cash_reconciled', 'target_id' => $p->id]);
        $this->blocked(fn () => $cash->reconcile($this->admin(), $p->id, $this->decision('pending_cash_confirmation')));
    }

    public function test_cash_refund_needs_return_acknowledgements_then_separate_processing(): void
    {
        $p = $this->obligation();
        $cash = app(CashService::class);
        $admin = $this->admin();
        $cash->arrange($p->customer, $p->id);
        $cash->reconcile($admin, $p->id, $this->decision('pending_cash_confirmation'));
        $refund = $this->refund($p->fresh(), '1200.00');
        $this->approve($refund, $admin);
        $this->blocked(fn () => app(RefundService::class)->decide($admin, $refund->id, 'process', $this->decision('approved')));
        $cash->acknowledge($p->customer, $p->id, $this->position(), $refund->id);
        $cash->acknowledge($p->provider, $p->id, $this->position(), $refund->id);
        $this->assertSame('approved', $refund->fresh()->status);
        app(RefundService::class)->decide($admin, $refund->id, 'process', $this->decision('approved'));
        $this->assertSame('cash_return_acknowledged', $refund->fresh()->transaction->processing_kind);
        $this->assertSame('120.00', $p->fresh()->commission_reversed);
        $this->assertSame(108000, FinancialAnalytics::metrics()['commission_receivable']);
        $this->assertSame(0, FinancialAnalytics::metrics()['cash_balance']);
        $this->assertNull($p->fresh()->payout);
        $this->journalBalances();
    }

    public function test_cash_commission_settlement_is_separate_held_and_idempotent(): void
    {
        $p = $this->obligation();
        $cash = app(CashService::class);
        $admin = $this->admin();
        $cash->arrange($p->customer, $p->id);
        $this->blocked(fn () => $cash->settle($admin, $p->id, $this->decision('pending_cash_confirmation')));
        $cash->reconcile($admin, $p->id, $this->decision('pending_cash_confirmation'));
        $r = $this->refund($p->fresh());
        $this->blocked(fn () => $cash->settle($admin, $p->id, $this->decision('cash_acknowledged')));
        $this->approve($r, $admin);
        $cash->reconcile($admin, $p->id, $this->decision('approved'), $r->id);
        app(RefundService::class)->decide($admin, $r->id, 'process', $this->decision('approved'));
        $cash->settle($admin, $p->id, $this->decision('partially_refunded'));
        $this->blocked(fn () => $cash->settle($admin, $p->id, $this->decision('partially_refunded')));
        $this->blocked(fn () => $this->refund($p->fresh()));
        $this->assertDatabaseCount('commission_settlements', 1);
        $this->assertSame('1190.00', CommissionSettlement::sole()->amount);
        $this->assertSame(0, FinancialAnalytics::metrics()['commission_receivable']);
        $this->assertSame(119000, FinancialAnalytics::metrics()['cash_balance']);
        $this->journalBalances();
    }

    public function test_discounted_refunds_allocate_customer_provider_commission_and_subsidy(): void
    {
        $p = $this->obligation();
        $this->offer();
        $this->charge($p, 'minipay', 'MINIPAY5');
        $this->blocked(fn () => $this->refund($p->fresh(), '12000.00'));
        $r = $this->refund($p->fresh(), '5700.00');
        $admin = $this->approve($r);
        app(RefundService::class)->decide($admin, $r->id, 'process', $this->decision('approved'));
        $p->refresh();
        $this->assertSame('600.00', $p->commission_reversed);
        $this->assertSame('300.00', $p->promotion_reversed);
        $this->assertSame('5400.00', $p->provider_reversed);
        $this->assertSame('5400.00', $p->payout->payout_amount);
        $this->assertSame('5700.00', Money::decimal(RefundService::available($p)));
        $r2 = $this->refund($p, '5700.00');
        $this->approve($r2, $admin);
        app(RefundService::class)->decide($admin, $r2->id, 'process', $this->decision('approved'));
        $p->refresh();
        $this->assertSame('refunded', $p->status);
        $this->assertSame('cancelled', $p->payout->status);
        $this->assertSame('1200.00', $p->commission_reversed);
        $this->assertSame('600.00', $p->promotion_reversed);
        $this->assertSame(0, FinancialAnalytics::metrics()['commission']);
        $this->assertSame(0, FinancialAnalytics::metrics()['cash_balance']);
        $this->journalBalances();
    }

    public function test_cent_refunds_and_large_proportions_are_exact(): void
    {
        $this->assertSame(999999999999, SettlementMath::proportion(999999999999, 999999999999, 999999999999));
        $this->assertSame(500000000000, SettlementMath::proportion(999999999999, 1, 2));
        $p = $this->obligation('1.00');
        $this->charge($p, 'card');
        foreach (['0.29', '0.71'] as $amount) {
            $r = $this->refund($p->fresh(), $amount);
            $admin = $this->approve($r);
            app(RefundService::class)->decide($admin, $r->id, 'process', $this->decision('approved'));
        }
        $this->assertSame('0.10', $p->fresh()->commission_reversed);
        $this->assertSame('0.90', $p->fresh()->provider_reversed);
        $this->journalBalances();
    }

    public function test_commission_updates_preserve_existing_and_legacy_snapshots(): void
    {
        $p = $this->obligation();
        $admin = $this->admin();
        app(FinanceConfigService::class)->commission($admin, ['rate' => '12.50', 'expected_version' => 1, 'reason' => 'New demonstration commission terms for future proposals.']);
        $this->assertSame(1250, PlatformCommissionSetting::latest('id')->value('rate_bps'));
        $this->charge($p);
        $this->assertSame('1200.00', $p->fresh()->commission_amount);
        $legacy = $this->paid();
        $this->assertSame('0.00', $legacy->commission_amount);
        $this->blocked(fn () => app(FinanceConfigService::class)->commission($admin, ['rate' => '15.00', 'expected_version' => 1, 'reason' => 'Reject stale policy change from another administrator.']));
        $this->expectException(\LogicException::class);
        $p->fresh()->forceFill(['commission_amount' => '1.00'])->save();
    }

    public function test_new_proposal_snapshots_disclosed_policy_and_rejects_stale_terms(): void
    {
        $a = $this->ready('selected');
        $task = $a->post;
        // Use a separate real open task and provider through the F3 service.
        $task = $task->replicate();
        $task->title = 'A fresh task with disclosed commission';
        $task->status = 'open';
        $task->save();
        $provider = User::factory()->create(['account_type' => 'provider']);
        $this->actingAs($provider)->get(route('provider.bids.create', $task->id))->assertOk()->assertSee('10.00%')->assertSee('commission_policy_id');
        $bid = app(BidService::class)->submit($provider, $task->id, ['amount' => '12000.00', 'message' => 'I agree to the disclosed commission for this work.', 'commission_policy_id' => 1]);
        $this->assertSame(1000, $bid->commission_bps);
        app(FinanceConfigService::class)->commission($this->admin(), ['rate' => '15.00', 'expected_version' => 1, 'reason' => 'Update future proposals without rewriting accepted terms.']);
        $selection = app(BidAcceptanceService::class)->accept($task->customer, $task->id, $bid->id);
        $this->assertSame(1000, $selection->commission_bps);
        $newTask = $task->replicate();
        $newTask->status = 'open';
        $newTask->save();
        $this->blocked(fn () => app(BidService::class)->submit($provider, $newTask->id, ['amount' => '100.00', 'message' => 'This stale policy should not silently be replaced.', 'commission_policy_id' => 1]));
        $this->postJson(route('provider.bids.store', $newTask->id), ['amount' => '100.00', 'message' => 'Missing policy consent should not create a proposal.'])->assertUnprocessable()->assertJsonValidationErrors('commission_policy_id');
    }

    public function test_admin_offer_creation_publication_future_editing_and_audit(): void
    {
        $admin = $this->admin();
        $data = ['title' => 'Future welcome', 'code' => 'welcome100', 'eligible_method' => 'minipay', 'discount_type' => 'fixed', 'discount_value' => '100.00', 'maximum_discount' => '100.00', 'minimum_order' => '200.00', 'starts_at' => now()->addDay()->toDateTimeString(), 'ends_at' => now()->addDays(2)->toDateTimeString(), 'usage_limit' => 5, 'per_customer_limit' => 1, 'first_payment_only' => 1, 'reason' => 'Create a controlled future platform-funded offer.', 'expected_version' => 0, 'confirmed' => '1'];
        $this->actingAs($admin)->post(route('admin.offers.store'), $data)->assertRedirect()->assertSessionHasNoErrors();
        $offer = PaymentOffer::sole();
        $this->assertSame('inactive', $offer->status);
        $this->assertSame('WELCOME100', $offer->code);
        $this->patch(route('admin.offers.update', $offer->id), array_replace($data, ['title' => 'Revised future offer', 'expected_version' => 1]))->assertSessionHasNoErrors();
        $this->post(route('admin.offers.activate', $offer->id), ['reason' => $data['reason'], 'expected_version' => 2, 'confirmed' => '1'])->assertSessionHasNoErrors();
        $this->assertSame('active', $offer->fresh()->status);
        $this->patchJson(route('admin.offers.update', $offer->id), array_replace($data, ['expected_version' => 3]))->assertUnprocessable();
        $this->postJson(route('admin.offers.deactivate', $offer->id), ['reason' => $data['reason'], 'expected_version' => 1, 'confirmed' => '1'])->assertUnprocessable();
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'offer_activate', 'target_id' => $offer->id]);
        foreach (['/admin/minipay', '/admin/minipay/offers', '/admin/commission', '/admin/cash-payments', '/admin/commission-settlements'] as $url) {
            $this->get($url)->assertOk()->assertSee('Simulation Only');
        }
    }

    public function test_new_pages_actions_and_cash_identity_are_role_protected(): void
    {
        $p = $this->obligation();
        app(CashService::class)->arrange($p->customer, $p->id);
        $other = User::factory()->create(['account_type' => 'provider']);
        $this->actingAs($other)->get(route('provider.earnings.show', $p->id))->assertForbidden();
        $this->post(route('payments.cash-confirmation', $p->id), $this->position())->assertForbidden();
        $this->actingAs($p->provider)->get(route('provider.earnings.index'))->assertOk()->assertSee('Earnings / Cash confirmation');
        $this->get(route('provider.earnings.show', $p->id))->assertOk()->assertSee('Awaiting Cash Confirmation');
        foreach ([$p->customer, $p->provider] as $actor) {
            $this->actingAs($actor);
            foreach (['/admin/minipay', '/admin/minipay/offers', '/admin/commission', '/admin/cash-payments', '/admin/commission-settlements'] as $url) {
                $this->get($url)->assertForbidden();
            }
            $this->patch('/admin/commission', [])->assertForbidden();
            $this->post('/admin/minipay/offers', [])->assertForbidden();
        }
        $this->actingAs($p->customer)->postJson(route('payments.simulate-success', $p->id), ['payment_method' => 'bank', 'idempotency_key' => (string) Str::uuid(), 'confirmed' => '1'])->assertUnprocessable();
        $this->app->instance('env', 'local');
        $this->post(route('payments.cash-confirmation', $p->id), $this->position())->assertStatus(419);
        $p->customer->forceFill(['account_status' => 'suspended'])->save();
        $this->get(route('payments.show', $p->id))->assertRedirect(route('login'));
    }

    public function test_offer_redemption_and_cash_reconciliation_roll_back_on_failure(): void
    {
        $p = $this->obligation();
        $this->offer();
        FinancialLedgerEntry::creating(fn () => throw new \RuntimeException('Journal unavailable'));
        try {
            $this->charge($p, 'minipay', 'MINIPAY5');
            $this->fail('Collection committed without journal.');
        } catch (\RuntimeException $e) {
            $this->assertSame('Journal unavailable', $e->getMessage());
        } finally {
            FinancialLedgerEntry::flushEventListeners();
        }
        $this->assertDatabaseCount('payment_offer_redemptions', 0);
        $this->assertDatabaseCount('payment_transactions', 0);
        app(CashService::class)->arrange($p->customer, $p->id);
        AdminAuditLog::creating(fn () => throw new \RuntimeException('Audit unavailable'));
        try {
            app(CashService::class)->reconcile($this->admin(), $p->id, $this->decision('pending_cash_confirmation'));
            $this->fail('Reconciliation committed without audit.');
        } catch (\RuntimeException $e) {
            $this->assertSame('Audit unavailable', $e->getMessage());
        } finally {
            AdminAuditLog::flushEventListeners();
        }
        $this->assertSame('pending_cash_confirmation', $p->fresh()->status);
        $this->assertDatabaseCount('cash_reconciliations', 0);
        $this->assertDatabaseCount('payment_transactions', 0);
    }

    public function test_legacy_partial_refund_continues_without_invented_historical_snapshots(): void
    {
        $p = $this->paid();
        $r = $this->refund($p, '100.25');
        $admin = $this->approve($r);
        app(RefundService::class)->decide($admin, $r->id, 'process', $this->decision('approved'));
        DB::table('payments')->where('id', $p->id)->update(['snapshot_version' => null, 'payment_method' => null, 'commission_bps' => null, 'commission_amount' => null, 'provider_net_entitlement' => null, 'customer_payable_amount' => null, 'customer_discount_amount' => null, 'provider_reversed' => '0.00']);
        $history = $r->fresh()->transaction->getRawOriginal();
        $second = $this->refund($p->fresh(), '50.00');
        $this->approve($second, $admin);
        app(RefundService::class)->decide($admin, $second->id, 'process', $this->decision('approved'));
        $this->assertSame('800.00', $p->fresh()->payout->payout_amount);
        $this->assertSame('150.25', $p->fresh()->refunded_amount);
        $this->assertNull($p->fresh()->payment_method);
        $this->assertNull($p->fresh()->commission_amount);
        $this->assertSame($history, $r->fresh()->transaction->getRawOriginal());
        $this->journalBalances();
    }

    public function test_tiny_discounted_refunds_never_increase_provider_liability(): void
    {
        app(FinanceConfigService::class)->commission($this->admin(), ['rate' => '80.00', 'expected_version' => 1, 'reason' => 'Exercise a high demonstration rate and one-paisa rounding.']);
        $p = $this->obligation('0.05', null, 8000, 2);
        $this->offer(['discount_type' => 'fixed', 'discount_value' => '0.02', 'maximum_discount' => '0.02', 'minimum_order' => '0.00']);
        $this->charge($p, 'minipay', 'MINIPAY5');
        $previousNet = 1;
        for ($i = 0; $i < 3; $i++) {
            $r = $this->refund($p->fresh(), '0.01');
            $admin = $this->approve($r);
            app(RefundService::class)->decide($admin, $r->id, 'process', $this->decision('approved'));
            $net = Money::cents($p->fresh()->payout->payout_amount);
            $this->assertLessThanOrEqual($previousNet, $net);
            $previousNet = $net;
        }
        $this->assertSame('0.04', $p->fresh()->commission_reversed);
        $this->assertSame('0.01', $p->fresh()->provider_reversed);
        $this->assertSame('0.02', $p->fresh()->promotion_reversed);
        $this->assertSame('refunded', $p->fresh()->status);
        $this->journalBalances();
    }

    public function test_unfunded_offer_subsidy_holds_payout_without_reducing_entitlement(): void
    {
        $p = $this->obligation('100.00');
        $this->offer(['discount_type' => 'fixed', 'discount_value' => '50.00', 'maximum_discount' => '50.00', 'minimum_order' => '0.00']);
        $this->charge($p, 'minipay', 'MINIPAY5');
        $this->assertSame('90.00', $p->fresh()->payout->payout_amount);
        $this->blocked(fn () => app(PayoutService::class)->process($this->admin(), $p->fresh()->payout->id, $this->decision('pending')));
        $this->assertStringContainsString('funding', PayoutService::holdReason($p->fresh()->payout));
        $this->assertSame(5000, FinancialAnalytics::metrics()['cash_balance']);
        $this->journalBalances();
    }

    public function test_first_payment_and_customer_offer_caps_are_independently_enforced(): void
    {
        $p = $this->obligation();
        $this->charge($p, 'card');
        $next = $this->obligation('12000.00', $p->customer);
        $this->offer(['first_payment_only' => true, 'per_customer_limit' => 10]);
        $this->blocked(fn () => $this->charge($next, 'minipay', 'MINIPAY5'));
        $another = $this->obligation();
        $this->offer(['code' => 'CUSTOMER1', 'first_payment_only' => false]);
        $this->charge($another, 'minipay', 'CUSTOMER1');
        $repeat = $this->obligation('12000.00', $another->customer);
        $this->blocked(fn () => $this->charge($repeat, 'minipay', 'CUSTOMER1'));
    }

    public function test_admin_configuration_validation_csrf_and_audit_failure_are_atomic(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);
        foreach (['100.01', '-1', '1e2', '0.001'] as $rate) {
            $this->patchJson('/admin/commission', ['rate' => $rate, 'reason' => 'Reject an invalid demonstration commission rate.', 'expected_version' => 1, 'confirmed' => '1'])->assertUnprocessable();
        }
        AdminAuditLog::creating(fn () => throw new \RuntimeException('Audit unavailable'));
        try {
            app(FinanceConfigService::class)->commission($admin, ['rate' => '12.00', 'expected_version' => 1, 'reason' => 'This policy must roll back if its audit is unavailable.']);
            $this->fail('Unaudited policy committed.');
        } catch (\RuntimeException $e) {
            $this->assertSame('Audit unavailable', $e->getMessage());
        } finally {
            AdminAuditLog::flushEventListeners();
        }
        $this->assertDatabaseCount('platform_commission_settings', 1);
        $this->app->instance('env', 'local');
        $this->patch('/admin/commission', [])->assertStatus(419);
        $this->post('/admin/minipay/offers', [])->assertStatus(419);
    }

    public function test_upgrade_keeps_positive_amount_constraints_for_legacy_shaped_rows(): void
    {
        $a = $this->ready('completed');
        $this->expectException(QueryException::class);
        DB::table('payments')->insert(['reference' => 'SIM-INVALID-LEGACY', 'customer_id' => $a->post->customer_id, 'provider_id' => $a->provider_id, 'accepted_bid_id' => $a->accepted_bid_id, 'task_assignment_id' => $a->id, 'amount' => '-0.01']);
    }
}
