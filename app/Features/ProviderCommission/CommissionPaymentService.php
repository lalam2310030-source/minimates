<?php

namespace App\Features\ProviderCommission;

use App\Features\AdminManagement\ManagementService;
use App\Features\Payments\LedgerService;
use App\Features\Payments\Money;
use App\Features\Payments\SimulatedPaymentProcessor;
use App\Models\CommissionSettlement;
use App\Models\ProviderCommissionObligation;
use App\Models\ProviderCommissionPayment;
use App\Models\TaskAssignment;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CommissionPaymentService
{
    private function lock(User $provider, int $id): ProviderCommissionObligation
    {
        $identity = User::lockForUpdate()->findOrFail($provider->id);
        $reference = ProviderCommissionObligation::findOrFail($id);
        Gate::forUser($identity)->authorize('pay', $reference);
        $assignment = TaskAssignment::with(['post', 'acceptedBid', 'provider'])->lockForUpdate()->findOrFail($reference->task_assignment_id);
        $obligation = CommissionService::syncLocked($assignment, $identity);
        if (! $obligation) {
            throw ValidationException::withMessages(['commission' => 'Customer-confirmed work completion is required.']);
        }

        return $obligation->load('payment');
    }

    public static function payable(ProviderCommissionObligation $obligation): bool
    {
        return in_array($obligation->status, ['due', 'failed', 'payment_pending'], true) && $obligation->outstandingCents() > 0
            && $obligation->payment?->payment_method === 'cash' && in_array($obligation->payment->status, ['cash_acknowledged', 'partially_refunded'], true);
    }

    public function initiate(User $provider, int $id, string $method, string $key): ProviderCommissionPayment
    {
        return ManagementService::transaction(function () use ($provider, $id, $method, $key) {
            $obligation = $this->lock($provider, $id);
            if (! in_array($method, ['digital', 'card'], true)) {
                throw ValidationException::withMessages(['method' => 'Provider commission supports Digital Payment or Card only.']);
            }
            $key = strtolower($key);
            $existing = ProviderCommissionPayment::where('idempotency_key', $key)->lockForUpdate()->first();
            if ($existing) {
                if ($existing->obligation_id !== $id || $existing->provider_id !== $provider->id || $existing->method !== $method) {
                    throw ValidationException::withMessages(['idempotency_key' => 'This commission key belongs to another operation.']);
                }

                return $existing;
            }
            if (! self::payable($obligation)) {
                throw ValidationException::withMessages(['commission' => $obligation->hold_reason ?? 'Commission is already settled or no separate provider charge is due.']);
            }
            if ($obligation->attempts()->where('status', 'pending')->lockForUpdate()->first()) {
                throw ValidationException::withMessages(['commission' => 'An initiated attempt is awaiting its separate simulation result. Open that attempt.']);
            }
            $attempt = new ProviderCommissionPayment;
            $attempt->forceFill(['obligation_id' => $id, 'provider_id' => $provider->id, 'reference' => 'SIM-CAT-'.Str::ulid(), 'idempotency_key' => $key, 'method' => $method,
                'amount' => Money::decimal($obligation->outstandingCents()), 'status' => 'pending'])->save();
            CommissionService::refresh($obligation->task_assignment_id, $provider, 'commission_payment_initiated');

            return $attempt;
        });
    }

    public function verify(User $provider, int $id, int $attemptId, bool $success): ProviderCommissionPayment
    {
        return ManagementService::transaction(function () use ($provider, $id, $attemptId, $success) {
            $obligation = $this->lock($provider, $id);
            $attempt = ProviderCommissionPayment::where('obligation_id', $id)->where('provider_id', $provider->id)->lockForUpdate()->findOrFail($attemptId);
            $outcome = app(SimulatedPaymentProcessor::class)->outcome($success);
            if (! in_array($outcome, ['succeeded', 'failed'], true)) {
                throw ValidationException::withMessages(['commission' => 'The simulator did not return a supported verified result.']);
            }
            if ($attempt->status === $outcome) {
                return $attempt;
            }
            if ($attempt->status !== 'pending' || ! self::payable($obligation) || Money::cents($attempt->amount) !== $obligation->outstandingCents()) {
                throw ValidationException::withMessages(['commission' => 'This attempt is finalized, held or no longer matches the outstanding obligation. No additional charge was recorded.']);
            }
            $attempt->forceFill(['status' => $outcome, 'verified_at' => now(), 'result_note' => 'Simulation Only: server mock processor returned '.$outcome.'. No real funds moved.'])->save();
            if ($outcome === 'succeeded') {
                $settlement = new CommissionSettlement;
                $settlement->forceFill(['payment_id' => $obligation->payment_id, 'reference' => 'SIM-COM-'.Str::ulid(), 'amount' => $attempt->amount,
                    'provider_id' => $provider->id, 'obligation_id' => $id, 'provider_commission_payment_id' => $attempt->id, 'method' => $attempt->method,
                    'reason' => 'Provider-initiated '.$attempt->method.' commission settlement verified by the academic simulator.'])->save();
                LedgerService::legs($obligation->payment, $settlement->reference, 'commission_settlement_id', $settlement->id,
                    ['simulated_cash' => Money::cents($attempt->amount)], ['commission_receivable' => Money::cents($attempt->amount)]);
            }
            CommissionService::refresh($obligation->task_assignment_id, $provider, $outcome === 'succeeded' ? 'commission_payment_verified' : 'commission_payment_failed');

            return $attempt;
        });
    }
}
