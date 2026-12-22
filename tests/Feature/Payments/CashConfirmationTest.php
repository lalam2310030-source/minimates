<?php

namespace Tests\Feature\Payments;

use App\Features\AdminDisputes\AdminDisputeService;
use App\Features\Disputes\DisputeService;
use App\Features\PaymentMethods\CashMonitoring;
use App\Features\PaymentMethods\CashReviewService;
use App\Features\PaymentMethods\CashService;
use App\Features\Payments\PaymentService;
use App\Features\TaskProgress\TaskProgressService;
use App\Models\CashPaymentConfirmation;
use App\Models\DisputeStatusHistory;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class CashConfirmationTest extends TestCase
{
    use FinanceFixtures, RefreshDatabase;

    private function pendingCash(bool $customerAcknowledged = true): Payment
    {
        $a = $this->ready('completion_submitted');
        $a->acceptedBid->forceFill(['commission_bps' => 1000, 'commission_policy_id' => 1])->save();
        $a->forceFill(['commission_bps' => 1000, 'commission_policy_id' => 1])->save();
        app(TaskProgressService::class)->perform($a->post->customer, $a->id, 'confirmCompletion', 2);
        $p = app(PaymentService::class)->initiate($a->post->customer, $a->id);
        app(CashService::class)->arrange($p->customer, $p->id);
        if ($customerAcknowledged) {
            app(CashService::class)->acknowledge($p->customer, $p->id, $this->statement());
        }

        return $p->fresh();
    }

    private function statement(string $position = 'acknowledged', array $extra = []): array
    {
        return array_replace(['idempotency_key' => (string) Str::uuid(), 'confirmed' => '1', 'position' => $position], $extra);
    }

    public function test_dashboard_and_all_awaiting_queue_are_provider_scoped(): void
    {
        $own = $this->pendingCash();
        $other = $this->pendingCash();
        $this->actingAs($own->provider)->get('/provider/dashboard')->assertOk()->assertSee('Cash Payments Awaiting Confirmation')
            ->assertSee('Review / Confirm Cash Receipt')->assertSee($own->customer->name)->assertSee('acknowledged')
            ->assertSee(route('provider.earnings.show', $own->id), false)->assertDontSee(route('provider.earnings.show', $other->id), false);
        $this->get('/provider/earnings?cash=awaiting')->assertOk()->assertViewHas('assignments', fn ($a) => $a->pluck('id')->all() === [$own->task_assignment_id]);
        $this->get('/provider/earnings/'.$own->id)->assertOk()->assertSee($own->customer->name)->assertSee('BDT 950.25')->assertSee('Customer:')
            ->assertSee('I acknowledge receiving the claimed cash')->assertSee('I dispute the claimed cash handover')->assertSee('Submit provider cash confirmation');
        $this->getJson('/provider/earnings?cash=bogus')->assertUnprocessable();
    }

    public function test_matching_provider_confirmation_updates_only_cash_acknowledgement_and_receivable(): void
    {
        $p = $this->pendingCash();
        $position = $this->statement();
        $this->actingAs($p->provider)->post('/payments/'.$p->id.'/cash-confirmation', $position)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('cash_acknowledged', $p->fresh()->status);
        $this->assertDatabaseCount('cash_payment_confirmations', 2);
        $this->assertDatabaseCount('payment_transactions', 1);
        $this->assertDatabaseCount('provider_payouts', 0);
        $this->assertDatabaseCount('commission_settlements', 0);
        $this->assertDatabaseHas('financial_ledger_entries', ['payment_id' => $p->id, 'account_type' => 'commission_receivable', 'entry_type' => 'debit', 'amount' => '95.03']);
        $this->assertDatabaseMissing('financial_ledger_entries', ['payment_id' => $p->id, 'account_type' => 'simulated_cash']);
        $this->post('/payments/'.$p->id.'/cash-confirmation', $position)->assertRedirect()->assertSessionHasNoErrors();
        $this->postJson('/payments/'.$p->id.'/cash-confirmation', $this->statement())->assertUnprocessable();
        $this->assertDatabaseCount('payment_transactions', 1);
        $this->get('/provider/dashboard')->assertSee('No cash payments need your confirmation.');
        $this->assertSame(1, CashMonitoring::counts()['matching']);
    }

    public function test_conflict_opens_one_real_admin_case_and_duplicate_statement_is_safe(): void
    {
        $p = $this->pendingCash();
        $position = $this->statement('disputed');
        $this->actingAs($p->provider)->post('/payments/'.$p->id.'/cash-confirmation', $position)->assertRedirect()->assertSessionHasNoErrors();
        $case = CashReviewService::cases($p)->sole();
        $this->assertSame($p->provider_id, $case->complainant_id);
        $this->assertSame($p->customer_id, $case->respondent_id);
        $this->assertSame('submitted', $case->status);
        $this->assertSame('pending_cash_confirmation', $p->fresh()->status);
        $this->assertDatabaseCount('payment_transactions', 0);
        $this->assertDatabaseCount('financial_ledger_entries', 0);
        $this->assertDatabaseCount('provider_payouts', 0);
        $this->assertDatabaseHas('dispute_status_history', ['dispute_id' => $case->id, 'action' => 'cash_position_disputed', 'actor_id' => $p->provider_id]);
        $this->post('/payments/'.$p->id.'/cash-confirmation', $position)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('disputes', 1);
        $this->assertDatabaseCount('dispute_messages', 1);
        $this->assertDatabaseCount('dispute_status_history', 1);
        $this->actingAs($p->customer)->get('/payments/'.$p->id)->assertSee($case->reference)->assertSee('Cash claim pending or reviewed by administration');
        $this->actingAs($this->admin())->get('/admin/cash-payments?cash_state=conflicting')->assertOk()->assertSee($case->reference)->assertSee('Pending admin review');
    }

    public function test_existing_service_case_is_reused_without_changing_its_state_or_outcome(): void
    {
        $p = $this->pendingCash();
        $existing = app(DisputeService::class)->create($p->customer, ['service_type' => 'assignment', 'service_id' => $p->task_assignment_id, 'category' => 'quality', 'subject' => 'Existing service investigation', 'description' => 'Investigate the quality of the completed household service.']);
        app(CashService::class)->acknowledge($p->provider, $p->id, $this->statement('disputed'));
        $this->assertSame($existing->id, CashReviewService::cases($p)->sole()->id);
        $this->assertSame('submitted', $existing->fresh()->status);
        $this->assertSame(1, $existing->fresh()->version);
        $this->assertNull($existing->fresh()->resolution_type);
        $this->assertDatabaseCount('disputes', 1);
        $this->assertDatabaseHas('dispute_status_history', ['dispute_id' => $existing->id, 'action' => 'case_submitted']);
    }

    public function test_customer_dispute_before_provider_statement_also_queues_review(): void
    {
        $p = $this->pendingCash(false);
        app(CashService::class)->acknowledge($p->customer, $p->id, $this->statement('disputed'));
        app(CashService::class)->acknowledge($p->provider, $p->id, $this->statement());
        $this->assertSame('pending_cash_confirmation', $p->fresh()->status);
        $this->assertSame(1, CashReviewService::cases($p)->count());
        $this->assertSame(1, CashMonitoring::counts()['conflicting']);
        $this->assertSame(0, CashMonitoring::counts()['matching']);
    }

    public function test_monitoring_classifies_claims_and_shows_paginated_decision_history(): void
    {
        $pending = $this->pendingCash();
        $matching = $this->pendingCash();
        app(CashService::class)->acknowledge($matching->provider, $matching->id, $this->statement());
        $conflict = $this->pendingCash();
        app(CashService::class)->acknowledge($conflict->provider, $conflict->id, $this->statement('disputed'));
        $reconciled = $this->pendingCash();
        $admin = $this->admin();
        app(CashService::class)->reconcile($admin, $reconciled->id, $this->decision('pending_cash_confirmation'));
        $this->assertSame(['pending' => 1, 'matching' => 1, 'conflicting' => 1, 'reconciled' => 1], CashMonitoring::counts());
        $this->actingAs($admin);
        foreach (['pending' => $pending, 'matching' => $matching, 'conflicting' => $conflict, 'reconciled' => $reconciled] as $filter => $expected) {
            $this->get('/admin/cash-payments?cash_state='.$filter)->assertOk()->assertViewHas('payments', fn ($rows) => $rows->pluck('id')->all() === [$expected->id]);
        }
        $this->get('/admin/cash-payments')->assertSee('Historical cash reconciliation decisions')->assertSee($admin->name)->assertSee('Reviewed the academic simulation records');
        $this->get('/admin/financial-analytics')->assertSee('Cash Payment Monitoring');
        $this->get('/admin')->assertSee('Cash Payment Monitoring');
        $this->getJson('/admin/cash-payments?cash_state=unknown')->assertUnprocessable();
    }

    public function test_reconciliation_keeps_statements_case_and_financial_decisions_separate(): void
    {
        $p = $this->pendingCash();
        app(CashService::class)->acknowledge($p->provider, $p->id, $this->statement('disputed'));
        $case = CashReviewService::cases($p)->sole();
        $original = CashPaymentConfirmation::where('payment_id', $p->id)->get()->map->getRawOriginal()->all();
        $admin = $this->admin();
        $this->actingAs($admin)->post('/admin/cash-payments/'.$p->id.'/reconcile', $this->decision('pending_cash_confirmation'))->assertSessionHasNoErrors();
        $this->assertSame('cash_acknowledged', $p->fresh()->status);
        $this->assertSame('submitted', $case->fresh()->status);
        $this->assertSame($original, CashPaymentConfirmation::where('payment_id', $p->id)->get()->map->getRawOriginal()->all());
        $this->assertDatabaseCount('cash_reconciliations', 1);
        $this->assertDatabaseCount('commission_settlements', 0);
        $this->assertDatabaseCount('provider_payouts', 0);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'cash_reconciled', 'target_id' => $p->id]);
        $this->assertDatabaseHas('dispute_status_history', ['dispute_id' => $case->id, 'action' => 'cash_reconciliation_recorded', 'actor_id' => $admin->id]);
        $this->postJson('/admin/cash-payments/'.$p->id.'/reconcile', $this->decision('pending_cash_confirmation'))->assertUnprocessable();
        $this->postJson('/admin/commission-settlements/'.$p->id, $this->decision('cash_acknowledged'))->assertUnprocessable();
        $this->assertSame(0, CashMonitoring::counts()['conflicting']);
        $this->assertSame(1, CashMonitoring::counts()['reconciled']);
    }

    public function test_actual_actor_identity_cannot_be_spoofed_and_admin_routes_are_protected(): void
    {
        $p = $this->pendingCash(false);
        $otherCustomer = User::factory()->create(['account_type' => 'customer']);
        $otherProvider = User::factory()->create(['account_type' => 'provider']);
        foreach ([$otherCustomer, $otherProvider, $this->admin()] as $actor) {
            $this->actingAs($actor)->post('/payments/'.$p->id.'/cash-confirmation', $this->statement())->assertForbidden();
        }
        $this->actingAs($p->customer)->post('/payments/'.$p->id.'/cash-confirmation', $this->statement('acknowledged', ['party' => 'provider', 'actor_id' => $p->provider_id]))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('cash_payment_confirmations', ['payment_id' => $p->id, 'party' => 'customer', 'actor_id' => $p->customer_id]);
        $this->assertDatabaseMissing('cash_payment_confirmations', ['payment_id' => $p->id, 'party' => 'provider']);
        $this->assertSame('pending_cash_confirmation', $p->fresh()->status);
        foreach ([$p->customer, $p->provider] as $actor) {
            $this->actingAs($actor)->get('/admin/cash-payments')->assertForbidden();
            $this->post('/admin/cash-payments/'.$p->id.'/reconcile', $this->decision('pending_cash_confirmation'))->assertForbidden();
        }
        $this->actingAs($p->provider)->get('/provider/earnings/'.$p->id)->assertOk();
        $this->actingAs($otherProvider)->get('/provider/earnings/'.$p->id)->assertForbidden();
    }

    public function test_case_history_failure_rolls_back_disputed_statement_and_case(): void
    {
        $p = $this->pendingCash();
        DisputeStatusHistory::creating(fn () => throw new \RuntimeException('History unavailable'));
        try {
            app(CashService::class)->acknowledge($p->provider, $p->id, $this->statement('disputed'));
            $this->fail('Statement committed without review history.');
        } catch (\RuntimeException $e) {
            $this->assertSame('History unavailable', $e->getMessage());
        } finally {
            DisputeStatusHistory::flushEventListeners();
        }
        $this->assertDatabaseCount('cash_payment_confirmations', 1);
        $this->assertDatabaseCount('disputes', 0);
        $this->assertDatabaseCount('dispute_messages', 0);
        $this->assertSame('pending_cash_confirmation', $p->fresh()->status);
    }

    public function test_cash_actions_require_csrf_and_active_provider(): void
    {
        $p = $this->pendingCash();
        $this->actingAs($p->provider);
        $this->app->instance('env', 'local');
        $this->post('/payments/'.$p->id.'/cash-confirmation', $this->statement())->assertStatus(419);
        $this->actingAs($this->admin())->post('/admin/cash-payments/'.$p->id.'/reconcile', $this->decision('pending_cash_confirmation'))->assertStatus(419);
        $p->provider->forceFill(['account_status' => 'suspended'])->save();
        $this->actingAs($p->provider)->get('/provider/dashboard')->assertRedirect(route('login'));
        $this->assertSame('pending_cash_confirmation', $p->fresh()->status);
    }

    public function test_reconciliation_does_not_modify_a_previously_closed_case(): void
    {
        $p = $this->pendingCash();
        app(CashService::class)->acknowledge($p->provider, $p->id, $this->statement('disputed'));
        $case = CashReviewService::cases($p)->sole();
        $admin = $this->admin();
        foreach (['review', 'decision-pending', 'resolve'] as $action) {
            app(AdminDisputeService::class)->act($admin, $case->id, $action, ['expected_version' => $case->fresh()->version, 'reason' => 'Investigated the independent statements and recorded the party agreement.', 'outcome' => 'agreement_recorded']);
        }
        $before = $case->fresh()->getRawOriginal();
        $history = $case->history()->count();
        $messages = $case->messages()->count();
        app(CashService::class)->reconcile($admin, $p->id, $this->decision('pending_cash_confirmation'));
        $this->assertSame($before, $case->fresh()->getRawOriginal());
        $this->assertSame($history, $case->history()->count());
        $this->assertSame($messages, $case->messages()->count());
        $this->assertSame('cash_acknowledged', $p->fresh()->status);
        $this->assertDatabaseCount('cash_reconciliations', 1);
    }
}
