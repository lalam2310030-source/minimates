<?php

namespace App\Features\Payments;

use App\Models\Payment;
use App\Models\PlatformCommissionSetting;
use App\Models\TaskAssignment;
use Illuminate\Validation\ValidationException;

class FinanceLocks
{
    public static function payment(int $id): Payment
    {
        $reference = Payment::findOrFail($id);
        // Shared with dispute creation: case insertion and settlement cannot race past this lock.
        $assignment = TaskAssignment::with(['post', 'acceptedBid', 'provider'])->lockForUpdate()->findOrFail($reference->task_assignment_id);
        $payment = Payment::lockForUpdate()->findOrFail($id);
        self::validate($assignment, $payment);

        return $payment->setRelation('assignment', $assignment);
    }

    public static function validate(TaskAssignment $assignment, ?Payment $payment = null): void
    {
        $valid = $assignment->status === 'completed' && $assignment->completed_at !== null
            && $assignment->acceptedBid?->id === $assignment->accepted_bid_id && $assignment->acceptedBid->provider_id === $assignment->provider_id
            && $assignment->acceptedBid->post_id === $assignment->post_id && $assignment->provider?->isProvider()
            && Money::cents($assignment->acceptedBid->amount) > 0;
        if ($valid) {
            $bid = $assignment->acceptedBid;
            $rate = $assignment->commission_bps ?? 0;
            $policy = $assignment->commission_policy_id ? PlatformCommissionSetting::find($assignment->commission_policy_id) : null;
            $valid = $rate >= 0 && $rate <= 10000 && $assignment->commission_policy_id === $bid->commission_policy_id && $assignment->commission_bps === $bid->commission_bps
                && ($assignment->commission_policy_id ? $policy && $policy->rate_bps === $rate : $rate === 0);
        }
        if ($payment) {
            $valid = $valid && $payment->customer_id === $assignment->post->customer_id && $payment->provider_id === $assignment->provider_id
                && $payment->accepted_bid_id === $assignment->accepted_bid_id && $payment->payment_mode === 'simulated' && $payment->currency === 'BDT'
                && Money::cents($payment->amount) === Money::cents($assignment->acceptedBid->amount);
            if ($payment->snapshot_version !== null) {
                $commission = SettlementMath::rate(Money::cents($payment->amount), $assignment->commission_bps ?? 0);
                $valid = $valid && $payment->commission_policy_id === $assignment->commission_policy_id && $payment->commission_bps === ($assignment->commission_bps ?? 0)
                    && Money::cents($payment->commission_amount) === $commission && Money::cents($payment->provider_net_entitlement) === Money::cents($payment->amount) - $commission;
            }
        }
        if (! $valid) {
            throw ValidationException::withMessages(['payment' => 'Only an intact, customer-confirmed completed assignment is payable in this simulation.']);
        }
    }
}
