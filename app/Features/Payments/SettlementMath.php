<?php

namespace App\Features\Payments;

use App\Models\Payment;

class SettlementMath
{
    public static function rate(int $amount, int $basisPoints): int
    {
        return intdiv($amount * $basisPoints + 5000, 10000);
    }

    public static function paid(Payment $payment): int
    {
        return Money::cents($payment->customer_payable_amount ?? $payment->amount);
    }

    public static function commission(Payment $payment): int
    {
        return Money::cents($payment->commission_amount ?? '0.00');
    }

    public static function net(Payment $payment): int
    {
        return Money::cents($payment->provider_net_entitlement ?? $payment->amount) - self::providerReversed($payment);
    }

    public static function providerReversed(Payment $payment): int
    {
        // F8.3 had a known zero fee and no discount. Preserve unknown new fields,
        // deriving its existing provider reduction from actual processed refunds.
        return $payment->snapshot_version === null && $payment->customer_payable_amount === null
            ? Money::cents($payment->refunded_amount) : Money::cents($payment->provider_reversed);
    }

    // Cumulative allocation avoids penny drift across many partial refunds.
    public static function reversal(Payment $payment, int $refunded): array
    {
        $paid = self::paid($payment);
        $gross = Money::cents($payment->amount);
        // Values can exceed safe multiplication at DECIMAL(12,2) extremes.
        // Integer quotient/remainder long multiplication keeps all math exact.
        $grossReversed = self::proportion($gross, $refunded, $paid);
        // Allocate commission from cumulative reversed gross. Both commission and
        // provider reversal then remain monotone even for one-paisa refunds.
        $commission = self::proportion(self::commission($payment), $grossReversed, $gross);

        return ['commission_reversed' => $commission, 'promotion_reversed' => $grossReversed - $refunded, 'provider_reversed' => $grossReversed - $commission];
    }

    public static function proportion(int $value, int $numerator, int $denominator): int
    {
        if ($denominator <= 0 || $numerator < 0 || $numerator > $denominator) {
            throw new \LogicException('Invalid refund proportion.');
        }
        // value*numerator may overflow a 64-bit PHP int; decimal long division.
        $result = 0;
        $remainder = 0;
        foreach (str_split((string) $value) as $digit) {
            $part = $remainder * 10 + (int) $digit * $numerator;
            $result = $result * 10 + intdiv($part, $denominator);
            $remainder = $part % $denominator;
        }

        return $result + ($remainder * 2 >= $denominator ? 1 : 0);
    }
}
