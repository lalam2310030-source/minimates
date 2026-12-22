<?php

namespace Tests\Feature\Payments;

use App\Features\Payments\PaymentService;
use App\Models\FinancialLedgerEntry;
use App\Models\Payment;
use App\Models\PaymentTransaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class PaymentTest extends TestCase
{
    use FinanceFixtures, RefreshDatabase;

    public function test_completed_assignment_creates_one_trusted_obligation_and_unconfirmed_bookings_are_unavailable(): void
    {
        $a = $this->ready('completed');
        $this->actingAs($a->post->customer)->post('/payments/initiate', ['assignment_id' => $a->id, 'confirmed' => '1', 'amount' => '0.01', 'currency' => 'USD', 'status' => 'paid', 'customer_id' => 999])->assertRedirect();
        $payment = Payment::sole();
        $this->assertSame('950.25', $payment->amount);
        $this->assertSame('BDT', $payment->currency);
        $this->assertSame('pending', $payment->status);
        $this->post('/payments/initiate', ['assignment_id' => $a->id, 'confirmed' => '1'])->assertRedirect(route('payments.show', $payment->id));
        $this->assertDatabaseCount('payments', 1);
        $this->get('/payments/'.$payment->id)->assertOk()->assertSee('Simulation Only')->assertSee('BDT 950.25')->assertDontSee('name="card_number"', false);
        $booking = $a->post->customer->bookings()->create(['service_name' => 'Sample request', 'provider_name' => 'Display provider', 'amount' => 500, 'booking_date' => today(), 'status' => 'pending']);
        $this->get('/customer/bookings/'.$booking->id)->assertSee('Payment unavailable until service confirmation is implemented.');
        $this->postJson('/payments/initiate', ['booking_id' => $booking->id, 'confirmed' => '1'])->assertUnprocessable();
    }

    public function test_ownership_roles_incomplete_work_and_suspended_sessions_are_blocked(): void
    {
        $a = $this->ready('in_progress');
        $this->actingAs($a->post->customer)->postJson('/payments/initiate', ['assignment_id' => $a->id, 'confirmed' => '1'])->assertUnprocessable();
        $payment = $this->paid();
        $this->actingAs(User::factory()->create())->get('/payments/'.$payment->id)->assertForbidden();
        $this->post('/payments/initiate', ['assignment_id' => $payment->task_assignment_id, 'confirmed' => '1'])->assertNotFound();
        $this->post('/payments/'.$payment->id.'/simulate-success', ['idempotency_key' => (string) Str::uuid(), 'confirmed' => '1'])->assertForbidden();
        $this->actingAs($payment->provider)->get('/payments')->assertForbidden();
        $this->actingAs($payment->customer);
        $payment->customer->forceFill(['account_status' => 'suspended'])->save();
        $this->getJson('/payments')->assertForbidden();
        $this->assertGuest();
    }

    public function test_failed_attempt_retry_and_exact_idempotent_replay_preserve_history(): void
    {
        $a = $this->ready('completed');
        $service = app(PaymentService::class);
        $payment = $service->initiate($a->post->customer, $a->id);
        $failedKey = (string) Str::uuid();
        $successKey = (string) Str::uuid();
        $this->actingAs($a->post->customer)->post('/payments/'.$payment->id.'/simulate-failure', ['idempotency_key' => $failedKey, 'confirmed' => '1', 'status' => 'paid'])->assertRedirect();
        $this->assertSame('failed', $payment->fresh()->status);
        $this->assertDatabaseCount('financial_ledger_entries', 0);
        $this->post('/payments/'.$payment->id.'/simulate-success', ['idempotency_key' => $successKey, 'confirmed' => '1'])->assertRedirect();
        $this->post('/payments/'.$payment->id.'/simulate-success', ['idempotency_key' => strtoupper($successKey), 'confirmed' => '1'])->assertRedirect();
        $this->assertSame('paid', $payment->fresh()->status);
        $this->assertDatabaseCount('payment_transactions', 2);
        $this->assertDatabaseCount('financial_ledger_entries', 2);
        $this->assertDatabaseCount('provider_payouts', 1);
        $this->postJson('/payments/'.$payment->id.'/simulate-success', ['idempotency_key' => (string) Str::uuid(), 'confirmed' => '1'])->assertUnprocessable();
        $this->postJson('/payments/'.$payment->id.'/simulate-success', ['idempotency_key' => $failedKey, 'confirmed' => '1'])->assertUnprocessable();
        $this->get('/payments/'.$payment->id)->assertSee('Succeeded')->assertSee('Failed')->assertSee('not a real financial receipt');
        $this->assertSame('failed', PaymentTransaction::oldest('id')->first()->outcome);
    }

    public function test_cross_payment_key_reuse_and_browser_amount_changes_cannot_charge_another_amount(): void
    {
        $payment = $this->paid('0.29');
        $this->assertSame('0.29', PaymentTransaction::sole()->amount);
        $key = PaymentTransaction::sole()->idempotency_key;
        $a = $this->ready('completed');
        $next = app(PaymentService::class)->initiate($a->post->customer, $a->id);
        $this->actingAs($next->customer)->postJson('/payments/'.$next->id.'/simulate-success', ['idempotency_key' => $key, 'confirmed' => '1', 'amount' => '9999.00'])->assertUnprocessable();
        $this->assertSame('pending', $next->fresh()->status);
    }

    public function test_customer_history_is_private_paginated_and_filters_work(): void
    {
        $payment = $this->paid();
        $other = $this->paid();
        $this->actingAs($payment->customer)->get('/payments?status=paid')->assertOk()->assertSee($payment->reference)->assertDontSee($other->reference)->assertViewHas('payments', fn ($page) => $page->total() === 1);
        $this->get('/payments?status=failed')->assertViewHas('payments', fn ($page) => $page->total() === 0);
        $this->getJson('/payments?status=wrong')->assertUnprocessable();
    }

    public function test_ledger_failure_rolls_back_successful_attempt_and_payout_creation(): void
    {
        $a = $this->ready('completed');
        $service = app(PaymentService::class);
        $payment = $service->initiate($a->post->customer, $a->id);
        FinancialLedgerEntry::creating(fn () => DB::statement('INSERT INTO intentionally_missing_finance_ledger VALUES (1)'));
        try {
            $this->actingAs($payment->customer)->postJson('/payments/'.$payment->id.'/simulate-success', ['idempotency_key' => (string) Str::uuid(), 'confirmed' => '1'])->assertUnprocessable()->assertDontSee('intentionally_missing');
        } finally {
            FinancialLedgerEntry::flushEventListeners();
        }
        $this->assertSame('pending', $payment->fresh()->status);
        $this->assertDatabaseCount('payment_transactions', 0);
        $this->assertDatabaseCount('provider_payouts', 0);
        $this->assertDatabaseCount('financial_ledger_entries', 0);
    }

    public function test_financial_forms_drop_unrecognised_sensitive_input_before_validation_flash(): void
    {
        $a = $this->ready('completed');
        $payment = app(PaymentService::class)->initiate($a->post->customer, $a->id);
        $this->actingAs($payment->customer)->from('/payments/'.$payment->id)->post('/payments/'.$payment->id.'/simulate-success', ['confirmed' => '1', 'idempotency_key' => 'bad', 'card_number' => 'DO-NOT-STORE', 'pin' => 'DO-NOT-STORE'])->assertSessionHasErrors('idempotency_key')->assertSessionMissing('_old_input.card_number')->assertSessionMissing('_old_input.pin');
        $this->assertDatabaseCount('payment_transactions', 0);
    }

    public function test_checkout_attempts_do_not_exhaust_existing_dispute_or_refund_limits(): void
    {
        $a = $this->ready('completed');
        $payment = app(PaymentService::class)->initiate($a->post->customer, $a->id);
        $this->actingAs($payment->customer);
        for ($i = 0; $i < 5; $i++) {
            $this->post('/payments/'.$payment->id.'/simulate-failure', ['idempotency_key' => (string) Str::uuid(), 'confirmed' => '1'])->assertRedirect();
        }
        $this->post('/payments/'.$payment->id.'/simulate-success', ['idempotency_key' => (string) Str::uuid(), 'confirmed' => '1'])->assertRedirect();
        $this->post('/disputes', ['service_type' => 'assignment', 'service_id' => $a->id, 'category' => 'quality', 'subject' => 'Separate service concern after checkout', 'description' => 'This existing service complaint workflow must remain available after several simulated payment attempts.'])->assertRedirect();
        $this->post('/payments/'.$payment->id.'/refund', ['requested_amount' => '1.00', 'reason' => 'Separate refund review after the completed checkout flow.', 'confirmed' => '1'])->assertRedirect();
    }
}
