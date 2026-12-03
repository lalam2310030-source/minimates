<?php

namespace App\Features\PaymentOffers;

use App\Features\Payments\Money;
use App\Features\Payments\SettlementMath;
use App\Models\Payment;
use App\Models\PaymentOffer;
use App\Models\PaymentOfferRedemption;
use Illuminate\Validation\ValidationException;

class OfferService
{
    public function quote(Payment $payment, string $method, ?string $code, bool $locked = false): array
    {
        if (! $code) {
            return [null, 0];
        }
        $query = PaymentOffer::where('code', strtoupper(trim($code)));
        $offer = ($locked ? $query->lockForUpdate() : $query)->first();
        $fail = fn () => throw ValidationException::withMessages(['promo_code' => 'This offer is unavailable for this checkout. Check its dates, method, minimum and usage limits.']);
        if (! $offer || $offer->status !== 'active' || $offer->eligible_method !== $method || $offer->starts_at->isFuture() || ! $offer->ends_at->isFuture()
            || Money::cents($payment->amount) < Money::cents($offer->minimum_order)) {
            $fail();
        }
        $usage = PaymentOfferRedemption::where('offer_id', $offer->id);
        // Current reads are required after waiting for the offer/customer locks.
        if ($locked) {
            $usage->lockForUpdate();
        }
        if ((clone $usage)->count() >= $offer->usage_limit || (clone $usage)->where('customer_id', $payment->customer_id)->count() >= $offer->per_customer_limit) {
            $fail();
        }
        if ($offer->first_payment_only) {
            $prior = Payment::where('customer_id', $payment->customer_id)->whereNotNull('paid_at')->whereKeyNot($payment->id);
            if (($locked ? $prior->lockForUpdate()->first() : $prior->first()) !== null) {
                $fail();
            }
        }
        $gross = Money::cents($payment->amount);
        $discount = $offer->discount_type === 'fixed' ? Money::cents($offer->discount_value) : SettlementMath::rate($gross, Money::cents($offer->discount_value));
        // A positive payable amount is required; free services are outside this feature.
        $discount = min($discount, Money::cents($offer->maximum_discount), $gross - 1);
        if ($discount <= 0) {
            $fail();
        }

        return [$offer, $discount];
    }
}
