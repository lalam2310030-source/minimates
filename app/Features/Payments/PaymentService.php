<?php

namespace App\Features\Payments;

use App\Features\AdminManagement\ManagementService;
use App\Models\Payment;
use App\Models\PaymentTransaction;
use App\Models\ProviderPayout;
use App\Models\TaskAssignment;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PaymentService
{
    public function initiate(User $customer, int $assignmentId): Payment
    {
        return ManagementService::transaction(function () use ($customer, $assignmentId) {
            $identity = User::lockForUpdate()->findOrFail($customer->id);
            Gate::forUser($identity)->authorize('create', Payment::class);
            $assignment = TaskAssignment::with(['post', 'acceptedBid', 'provider'])->whereHas('post', fn ($q) => $q->where('customer_id', $identity->id))->lockForUpdate()->findOrFail($assignmentId);
            FinanceLocks::validate($assignment);
            $existing = Payment::where('task_assignment_id', $assignmentId)->first();
            if ($existing) {
                return $existing;
            }
            $payment = new Payment;
            $payment->forceFill(['reference' => 'SIM-PAY-'.Str::ulid(), 'customer_id' => $identity->id, 'provider_id' => $assignment->provider_id, 'accepted_bid_id' => $assignment->accepted_bid_id,
                'task_assignment_id' => $assignmentId, 'amount' => $assignment->acceptedBid->amount, 'refunded_amount' => '0.00', 'currency' => 'BDT', 'payment_mode' => 'simulated', 'status' => 'pending'])->save();

            return $payment;
        });
    }

    public function attempt(User $customer, int $id, string $key, bool $success): PaymentTransaction
    {
        $key = strtolower($key);

        return ManagementService::transaction(function () use ($customer, $id, $key, $success) {
            $identity = User::lockForUpdate()->findOrFail($customer->id);
            $payment = FinanceLocks::payment($id);
            Gate::forUser($identity)->authorize('pay', $payment);
            $outcome = app(SimulatedPaymentProcessor::class)->outcome($success);
            $existing = PaymentTransaction::where('idempotency_key', $key)->lockForUpdate()->first();
            if ($existing) {
                if ($existing->payment_id !== $id || $existing->outcome !== $outcome) {
                    throw ValidationException::withMessages(['idempotency_key' => 'This checkout key cannot be reused for a different operation.']);
                }

                return $existing;
            }
            if (! in_array($payment->status, ['pending', 'failed'], true)) {
                throw ValidationException::withMessages(['payment' => 'This obligation already has a successful simulated payment.']);
            }
            $transaction = new PaymentTransaction;
            $transaction->forceFill(['payment_id' => $id, 'reference' => 'SIM-TRY-'.Str::ulid(), 'idempotency_key' => $key, 'amount' => $payment->amount, 'outcome' => $outcome, 'processed_at' => now()])->save();
            $payment->status = $success ? 'paid' : 'failed';
            if ($success) {
                $payment->paid_at = now();
                LedgerService::post($payment, $transaction->reference, 'payment_transaction_id', $transaction->id, Money::cents($payment->amount), true);
                $payout = new ProviderPayout;
                $payout->forceFill(['reference' => 'SIM-OUT-'.Str::ulid(), 'payment_id' => $id, 'task_assignment_id' => $payment->task_assignment_id, 'provider_id' => $payment->provider_id,
                    'gross_amount' => $payment->amount, 'platform_fee' => '0.00', 'payout_amount' => $payment->amount, 'status' => 'pending'])->save();
            }
            $payment->save();

            return $transaction;
        });
    }
}
