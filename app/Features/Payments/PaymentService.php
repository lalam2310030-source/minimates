<?php

namespace App\Features\Payments;

use App\Features\AdminManagement\ManagementService;
use App\Features\PaymentOffers\OfferService;
use App\Features\ProviderCommission\CommissionService;
use App\Models\Payment;
use App\Models\PaymentOffer;
use App\Models\PaymentOfferRedemption;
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
            $existing = Payment::where('task_assignment_id', $assignmentId)->lockForUpdate()->first();
            if ($existing) {
                CommissionService::syncLocked($assignment, $identity);

                return $existing;
            }
            $payment = new Payment;
            $payment->forceFill(['reference' => 'SIM-PAY-'.Str::ulid(), 'customer_id' => $identity->id, 'provider_id' => $assignment->provider_id, 'accepted_bid_id' => $assignment->accepted_bid_id,
                'task_assignment_id' => $assignmentId, 'amount' => $assignment->acceptedBid->amount, 'refunded_amount' => '0.00', 'currency' => 'BDT', 'payment_mode' => 'simulated', 'status' => 'pending',
                'snapshot_version' => 'f831', 'commission_policy_id' => $assignment->commission_policy_id, 'commission_bps' => $assignment->commission_bps ?? 0,
                'commission_amount' => Money::decimal(SettlementMath::rate(Money::cents($assignment->acceptedBid->amount), $assignment->commission_bps ?? 0)),
                'provider_net_entitlement' => Money::decimal(Money::cents($assignment->acceptedBid->amount) - SettlementMath::rate(Money::cents($assignment->acceptedBid->amount), $assignment->commission_bps ?? 0)),
                'customer_discount_amount' => '0.00', 'customer_payable_amount' => $assignment->acceptedBid->amount])->save();
            CommissionService::syncLocked($assignment, $identity, 'customer_payment_requested');

            return $payment;
        });
    }

    public function attempt(User $customer, int $id, string $key, bool $success, string $method = 'digital', ?string $code = null): PaymentTransaction
    {
        $key = strtolower($key);

        return ManagementService::transaction(function () use ($customer, $id, $key, $success, $method, $code) {
            $identity = User::lockForUpdate()->findOrFail($customer->id);
            $payment = FinanceLocks::payment($id);
            Gate::forUser($identity)->authorize('pay', $payment);
            if (! in_array($method, ['digital', 'card', 'minipay'], true)) {
                throw ValidationException::withMessages(['payment_method' => 'Choose Digital Payment, Card or MiniPay for electronic simulation.']);
            }
            $outcome = app(SimulatedPaymentProcessor::class)->outcome($success);
            $existing = PaymentTransaction::where('idempotency_key', $key)->lockForUpdate()->first();
            if ($existing) {
                $existingCode = $existing->offer_id ? PaymentOffer::findOrFail($existing->offer_id)->code : null;
                if ($existing->payment_id !== $id || $existing->outcome !== $outcome || ($existing->payment_method ?? 'digital') !== $method || $existingCode !== ($code ? strtoupper(trim($code)) : null)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'This checkout key cannot be reused for a different operation.']);
                }

                return $existing;
            }
            if (! in_array($payment->status, ['pending', 'failed'], true)) {
                throw ValidationException::withMessages(['payment' => 'This obligation already has a successful simulated payment.']);
            }
            [$offer, $discount] = app(OfferService::class)->quote($payment, $method, $code, true);
            $payable = Money::cents($payment->amount) - $discount;
            $transaction = new PaymentTransaction;
            $transaction->forceFill(['payment_id' => $id, 'reference' => 'SIM-TRY-'.Str::ulid(), 'idempotency_key' => $key, 'amount' => Money::decimal($payable), 'outcome' => $outcome, 'processed_at' => now(), 'payment_method' => $method, 'offer_id' => $offer?->id, 'discount_amount' => Money::decimal($discount)])->save();
            $payment->status = $success ? 'paid' : 'failed';
            $payment->payment_method = $method;
            if ($success) {
                $payment->paid_at = now();
                // Legacy unpaid obligations acquire no invented commission terms.
                $payment->forceFill(['customer_discount_amount' => Money::decimal($discount), 'customer_payable_amount' => Money::decimal($payable), 'applied_offer_id' => $offer?->id, 'offer_funding_source' => $offer ? 'platform' : null]);
                if ($offer) {
                    $redemption = new PaymentOfferRedemption;
                    $redemption->forceFill(['offer_id' => $offer->id, 'payment_id' => $id, 'payment_transaction_id' => $transaction->id, 'customer_id' => $identity->id, 'discount_amount' => Money::decimal($discount)])->save();
                }
                LedgerService::collection($payment, $transaction);
                $payout = new ProviderPayout;
                $payout->forceFill(['reference' => 'SIM-OUT-'.Str::ulid(), 'payment_id' => $id, 'task_assignment_id' => $payment->task_assignment_id, 'provider_id' => $payment->provider_id,
                    'gross_amount' => $payment->amount, 'platform_fee' => Money::decimal(SettlementMath::commission($payment)), 'payout_amount' => Money::decimal(SettlementMath::net($payment)), 'status' => SettlementMath::net($payment) === 0 ? 'cancelled' : 'pending'])->save();
            }
            $payment->save();
            CommissionService::refresh($payment->task_assignment_id, $identity, 'customer_payment_attempt_recorded');

            return $transaction;
        });
    }
}
