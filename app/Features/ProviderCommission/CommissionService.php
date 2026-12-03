<?php

namespace App\Features\ProviderCommission;

use App\Features\AdminManagement\ManagementService;
use App\Features\PaymentMethods\CashService;
use App\Features\Payments\FinanceLocks;
use App\Features\Payments\Money;
use App\Features\Payments\SettlementMath;
use App\Features\Refunds\RefundService;
use App\Models\AdminAuditLog;
use App\Models\CommissionObligationHistory;
use App\Models\CommissionSettlement;
use App\Models\Dispute;
use App\Models\FinancialLedgerEntry;
use App\Models\Payment;
use App\Models\PaymentTransaction;
use App\Models\ProviderCommissionObligation;
use App\Models\ProviderCommissionPayment;
use App\Models\ProviderPayout;
use App\Models\TaskAssignment;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CommissionService
{
    public static function refresh(int $assignmentId, ?User $actor = null, string $event = 'settlement_synchronized'): ?ProviderCommissionObligation
    {
        return ManagementService::transaction(function () use ($assignmentId, $actor, $event) {
            $assignment = TaskAssignment::with(['post', 'acceptedBid', 'provider'])->lockForUpdate()->findOrFail($assignmentId);

            return self::syncLocked($assignment, $actor, $event);
        });
    }

    public static function ledgerCents(int $paymentId, string $account, string $direction, ?int $settlementId = null, ?int $payoutId = null): int
    {
        $query = FinancialLedgerEntry::where('payment_id', $paymentId)->where('account_type', $account)->where('entry_type', $direction);
        if ($settlementId !== null) {
            $query->where('commission_settlement_id', $settlementId);
        }
        if ($payoutId !== null) {
            $query->where('provider_payout_id', $payoutId);
        }
        $type = $query->getConnection()->getDriverName() === 'mysql' ? 'SIGNED' : 'INTEGER';

        return (int) $query->selectRaw("COALESCE(SUM(CAST(ROUND(amount * 100, 0) AS $type)),0) AS total")->value('total');
    }

    private static function state(ProviderCommissionObligation $record): array
    {
        $result = $record->only(['payment_id', 'status', 'financial_status', 'commission_reversed', 'amount_settled', 'settlement_mechanism', 'settlement_reference', 'hold_reason']);
        foreach (['settled_at', 'first_closed_at', 'last_reopened_at'] as $field) {
            $result[$field] = $record->$field?->toIso8601String();
        }

        return $result;
    }

    // Call only inside a transaction holding the assignment lock. Every financial
    // writer shares assignment -> payment -> obligation/operation -> case locks.
    public static function syncLocked(TaskAssignment $assignment, ?User $actor = null, string $event = 'settlement_synchronized'): ?ProviderCommissionObligation
    {
        if ($assignment->status !== 'completed' || ! $assignment->completed_at) {
            return null;
        }
        $assignment->loadMissing(['post', 'acceptedBid', 'provider']);
        $payment = Payment::where('task_assignment_id', $assignment->id)->lockForUpdate()->first();
        FinanceLocks::validate($assignment, $payment);
        $gross = Money::cents($assignment->acceptedBid->amount);
        $bps = $assignment->commission_bps ?? 0;
        $commission = SettlementMath::rate($gross, $bps);
        $record = ProviderCommissionObligation::where('task_assignment_id', $assignment->id)->lockForUpdate()->first();
        $new = ! $record;
        if ($new) {
            $record = new ProviderCommissionObligation;
            $record->forceFill(['reference' => 'SIM-COD-'.Str::ulid(), 'task_assignment_id' => $assignment->id, 'accepted_bid_id' => $assignment->accepted_bid_id,
                'provider_id' => $assignment->provider_id, 'customer_id' => $assignment->post->customer_id, 'commission_policy_id' => $assignment->commission_policy_id,
                'gross_amount' => Money::decimal($gross), 'commission_bps' => $bps, 'commission_amount' => Money::decimal($commission), 'provider_net_entitlement' => Money::decimal($gross - $commission)]);
        } elseif ($record->provider_id !== $assignment->provider_id || $record->customer_id !== $assignment->post->customer_id || $record->accepted_bid_id !== $assignment->accepted_bid_id
            || Money::cents($record->gross_amount) !== $gross || $record->commission_bps !== $bps || $record->commission_policy_id !== $assignment->commission_policy_id || Money::cents($record->commission_amount) !== $commission) {
            throw ValidationException::withMessages(['commission' => 'The agreed commission source is inconsistent. Financial reconciliation is required.']);
        }
        $before = $new ? null : self::state($record);
        $reversed = $payment ? Money::cents($payment->commission_reversed) : 0;
        $target = $commission - $reversed;
        $hardHold = null;
        if (Dispute::where('task_assignment_id', $assignment->id)->holdingSettlement()->lockForUpdate()->first()) {
            $hardHold = 'A service dispute or outstanding financial referral requires financial review.';
        }
        if ($payment && $payment->refunds()->whereIn('status', ['submitted', 'under_review', 'approved'])->lockForUpdate()->first()) {
            $hardHold = 'An unresolved customer refund holds final settlement.';
        }
        $transaction = $payment ? PaymentTransaction::where('payment_id', $payment->id)->where('outcome', 'succeeded')->lockForUpdate()->first() : null;
        $customerSettled = $payment && $payment->paid_at && $transaction && Money::cents($transaction->amount) === SettlementMath::paid($payment)
            && in_array($payment->status, ['paid', 'cash_acknowledged', 'partially_refunded', 'refunded'], true);
        $cash = $payment?->payment_method === 'cash';
        if ($cash && $customerSettled && ! CashService::confirmed($payment)) {
            $customerSettled = false;
        }
        if ($payment && $payment->paid_at && ! $customerSettled) {
            $hardHold = 'Customer payment verification records require reconciliation.';
        }
        $payout = $payment ? ProviderPayout::where('payment_id', $payment->id)->lockForUpdate()->first() : null;
        $settlement = $payment ? CommissionSettlement::where('payment_id', $payment->id)->lockForUpdate()->first() : null;
        $settlementVerified = false;
        if ($settlement?->provider_commission_payment_id) {
            $verifiedAttempt = ProviderCommissionPayment::whereKey($settlement->provider_commission_payment_id)->where('obligation_id', $record->id)
                ->where('provider_id', $assignment->provider_id)->where('status', 'succeeded')->where('processing_mode', 'simulated')->where('currency', 'BDT')->whereNotNull('verified_at')->lockForUpdate()->first();
            $settlementVerified = $verifiedAttempt && Money::cents($verifiedAttempt->amount) === $target && $verifiedAttempt->method === $settlement->method;
        } elseif ($settlement?->admin_id) {
            $settlementVerified = AdminAuditLog::where('admin_id', $settlement->admin_id)->where('action', 'commission_settled_simulated')->where('target_type', 'payment')->where('target_id', $payment->id)->lockForUpdate()->first() !== null;
        }
        $settled = false;
        $mechanism = null;
        $reference = null;
        $sourceTime = null;
        if ($customerSettled && ! $cash && $payout && Money::cents($payout->gross_amount) === $gross && Money::cents($payout->platform_fee) === $commission
            && Money::cents($payout->payout_amount) === SettlementMath::net($payment)
            && self::ledgerCents($payment->id, 'commission_income', 'credit') - self::ledgerCents($payment->id, 'commission_income', 'debit') === $target) {
            $settled = true;
            $mechanism = 'withholding';
            $reference = $transaction->reference;
            $sourceTime = $transaction->processed_at;
        } elseif ($customerSettled && $cash && $settlement && $settlementVerified && $settlement->processing_mode === 'simulated' && Money::cents($settlement->amount) === $target
            && self::ledgerCents($payment->id, 'simulated_cash', 'debit', $settlement->id) === $target
            && self::ledgerCents($payment->id, 'commission_receivable', 'credit', $settlement->id) === $target) {
            $settled = true;
            $mechanism = $settlement->provider_commission_payment_id ? 'provider_simulation' : 'admin_simulation';
            $reference = $settlement->reference;
            $sourceTime = $settlement->created_at;
        }
        if ($customerSettled && ! $cash && $payout && SettlementMath::net($payment) > RefundService::available($payment)) {
            $hardHold = 'The platform-funded offer requires additional subsidy funding before final payout.';
        }
        if (($settlement || ($customerSettled && ! $cash)) && ! $settled) {
            $hardHold = 'Existing commission withholding or settlement requires reconciliation; no additional charge is allowed.';
        }
        $payoutVerified = $payout && $payout->status === 'processed' && self::ledgerCents($payment->id, 'provider_payable', 'debit', null, $payout->id) === Money::cents($payout->payout_amount)
            && self::ledgerCents($payment->id, 'simulated_cash', 'credit', null, $payout->id) === Money::cents($payout->payout_amount);
        if ($payout?->status === 'processed' && ! $payoutVerified) {
            $hardHold = 'The stored provider payout requires journal reconciliation before financial closure.';
        }
        $pending = $new ? null : $record->attempts()->where('status', 'pending')->lockForUpdate()->first();
        if ($pending && ($settled || $hardHold || Money::cents($pending->amount) !== $target)) {
            $pending->forceFill(['status' => 'cancelled', 'verified_at' => now(), 'result_note' => 'No charge executed: source balance, settlement or financial hold changed.'])->save();
            $pending = null;
        }
        $status = $target === 0 && ! $settled ? 'not_due' : ($settled ? ($commission === 0 ? 'not_due' : 'paid') : ($hardHold ? 'on_hold' : ($pending ? 'payment_pending' : 'due')));
        if ($status === 'due' && ! $new && $record->attempts()->latest('id')->value('status') === 'failed') {
            $status = 'failed';
        }
        $commissionSatisfied = $settled || $target === 0;
        $financial = $hardHold ? 'reconciliation_required' : (! $commissionSatisfied ? 'awaiting_commission' : 'open');
        $reason = $hardHold;
        if (! $reason && ! $customerSettled) {
            $reason = $cash ? 'Customer cash acknowledgements are still required.' : 'Awaiting a successful customer payment or claimed cash acknowledgement.';
        } elseif (! $reason && ! $commissionSatisfied) {
            $reason = 'Provider commission must be settled through Digital Payment or Card simulation.';
        }
        if ($customerSettled && $commissionSatisfied && ! $hardHold) {
            if ($cash || ($payout && ($payoutVerified || ($payout->status === 'cancelled' && SettlementMath::net($payment) === 0)))) {
                $financial = 'financially_closed';
                $reason = null;
            } else {
                $reason = 'Commission is already withheld; awaiting the separate simulated provider payout.';
            }
        }
        $record->forceFill(['payment_id' => $payment?->id, 'commission_reversed' => Money::decimal($reversed), 'amount_settled' => Money::decimal($settled ? $target : 0),
            'status' => $status, 'financial_status' => $financial, 'hold_reason' => $reason,
            'settlement_mechanism' => $mechanism ?? ($target === 0 ? ($commission === 0 ? 'zero_fee' : 'fully_refunded') : null), 'settlement_reference' => $reference]);
        if ($settled && $commission > 0) {
            $record->settled_at ??= $sourceTime;
        }
        if ($financial === 'financially_closed') {
            $record->first_closed_at ??= now();
        } elseif (($before['financial_status'] ?? '') === 'financially_closed') {
            $record->last_reopened_at = now();
        }
        $after = self::state($record);
        if ($new || $before !== $after) {
            $record->save();
            $history = new CommissionObligationHistory;
            $history->forceFill(['obligation_id' => $record->id, 'actor_id' => $actor?->id, 'event' => $new ? 'commission_assessed' : $event, 'metadata' => ['before' => $before, 'after' => $after]])->save();
        }

        return $record;
    }
}
