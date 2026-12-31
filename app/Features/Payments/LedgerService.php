<?php

namespace App\Features\Payments;

use App\Models\FinancialLedgerEntry;
use App\Models\Payment;
use App\Models\PaymentTransaction;

class LedgerService
{
    public static function legs(Payment $payment, string $reference, string $origin, int $id, array $debits, array $credits): void
    {
        if (array_sum($debits) !== array_sum($credits)) {
            throw new \LogicException('Unbalanced simulation journal.');
        }
        foreach (['debit' => $debits, 'credit' => $credits] as $type => $accounts) {
            foreach ($accounts as $account => $amount) {
                if ($amount < 0) {
                    throw new \LogicException('Negative simulation journal leg.');
                }
                if ($amount === 0) {
                    continue;
                }
                $entry = new FinancialLedgerEntry;
                $entry->forceFill(['operation_reference' => $reference, 'payment_id' => $payment->id, $origin => $id, 'account_type' => $account, 'entry_type' => $type, 'amount' => Money::decimal($amount), 'currency' => 'BDT', 'occurred_at' => now()])->save();
            }
        }
    }

    public static function collection(Payment $payment, PaymentTransaction $transaction): void
    {
        if ($payment->payment_method === 'cash') {
            self::legs($payment, $transaction->reference, 'payment_transaction_id', $transaction->id,
                ['commission_receivable' => SettlementMath::commission($payment)], ['commission_income' => SettlementMath::commission($payment)]);
        } else {
            self::legs($payment, $transaction->reference, 'payment_transaction_id', $transaction->id,
                ['simulated_cash' => SettlementMath::paid($payment), 'promotion_expense' => Money::cents($payment->customer_discount_amount ?? '0.00')],
                ['provider_payable' => SettlementMath::net($payment), 'commission_income' => SettlementMath::commission($payment)]);
        }
    }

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
