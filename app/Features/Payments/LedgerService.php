<?php

namespace App\Features\Payments;

use App\Models\FinancialLedgerEntry;
use App\Models\Payment;

class LedgerService
{
    public static function post(Payment $payment, string $reference, string $originColumn, int $originId, int $cents, bool $collection): void
    {
        if ($cents <= 0 || ! in_array($originColumn, ['payment_transaction_id', 'refund_transaction_id', 'provider_payout_id'], true)) {
            throw new \LogicException('Invalid simulation journal operation.');
        }
        foreach (['simulated_cash', 'provider_payable'] as $account) {
            $debit = $collection ? $account === 'simulated_cash' : $account === 'provider_payable';
            $entry = new FinancialLedgerEntry;
            $entry->forceFill(['operation_reference' => $reference, 'payment_id' => $payment->id, $originColumn => $originId, 'account_type' => $account, 'entry_type' => $debit ? 'debit' : 'credit', 'amount' => Money::decimal($cents), 'currency' => 'BDT', 'occurred_at' => now()])->save();
        }
    }
}
