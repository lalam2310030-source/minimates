<?php

namespace App\Features\Refunds;

use App\Features\AdminManagement\ManagementService;
use App\Features\PaymentMethods\CashService;
use App\Features\Payments\FinanceLocks;
use App\Features\Payments\LedgerService;
use App\Features\Payments\Money;
use App\Features\Payments\SettlementMath;
use App\Features\ProviderCommission\CommissionService;
use App\Models\Dispute;
use App\Models\Payment;
use App\Models\ProviderPayout;
use App\Models\RefundRequest;
use App\Models\RefundTransaction;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RefundService
{
    public static function available(Payment $payment): int
    {
        return SettlementMath::paid($payment) - Money::cents($payment->refunded_amount);
    }

    private static function eligible(Payment $payment, int $amount): void
    {
        if (! in_array($payment->status, ['paid', 'cash_acknowledged', 'partially_refunded'], true) || $amount <= 0 || $amount > self::available($payment)
            || $payment->payout()->where('status', 'processed')->lockForUpdate()->first() !== null
            || $payment->commissionSettlement()->lockForUpdate()->first() !== null) {
            throw ValidationException::withMessages(['requested_amount' => 'The refund exceeds available simulated funds, is unpaid, or funds have already been paid out. Settlement adjustments are not implemented.']);
        }
    }

    public function request(User $customer, int $id, array $data): RefundRequest
    {
        return ManagementService::transaction(function () use ($customer, $id, $data) {
            $identity = User::lockForUpdate()->findOrFail($customer->id);
            $payment = FinanceLocks::payment($id);
            Gate::forUser($identity)->authorize('pay', $payment);
            $amount = Money::cents($data['requested_amount']);
            self::eligible($payment, $amount);
            if ($payment->refunds()->whereIn('status', ['submitted', 'under_review', 'approved'])->lockForUpdate()->first() !== null) {
                throw ValidationException::withMessages(['reason' => 'This payment already has an unresolved refund request.']);
            }
            $disputeId = $data['dispute_id'] ?? null;
            if ($disputeId) {
                $valid = Dispute::whereKey($disputeId)->where('task_assignment_id', $payment->task_assignment_id)->forParticipant($identity)->where('status', 'resolved')->where('resolution_type', 'manual_financial_review')->lockForUpdate()->first() !== null;
                if (! $valid) {
                    throw ValidationException::withMessages(['dispute_id' => 'Select a related resolved case that explicitly recommends manual financial review.']);
                }
            }
            $refund = new RefundRequest;
            $refund->forceFill(['reference' => 'SIM-REQ-'.Str::ulid(), 'payment_id' => $id, 'customer_id' => $identity->id, 'requested_amount' => Money::decimal($amount),
                'reason' => $data['reason'], 'status' => 'submitted', 'dispute_id' => $disputeId])->save();
            CommissionService::refresh($payment->task_assignment_id, $identity, 'customer_refund_requested');

            return $refund;
        });
    }

    public function decide(User $admin, int $id, string $action, array $data): void
    {
        ManagementService::authorize($admin);
        $reference = RefundRequest::findOrFail($id);
        ManagementService::transaction(function () use ($admin, $reference, $action, $data) {
            $payment = FinanceLocks::payment($reference->payment_id);
            $refund = RefundRequest::lockForUpdate()->findOrFail($reference->id);
            ManagementService::expect($refund->status, $data['expected_status']);
            $allowed = ['review' => ['submitted'], 'approve' => ['under_review'], 'reject' => ['under_review'], 'process' => ['approved']];
            if (! in_array($refund->status, $allowed[$action] ?? [], true)) {
                throw ValidationException::withMessages(['state' => 'This refund action is unavailable. Refresh and review the current request.']);
            }
            $before = $refund->status;
            $next = ['review' => 'under_review', 'approve' => 'approved', 'reject' => 'rejected', 'process' => 'processed'][$action];
            if (in_array($action, ['approve', 'process'], true)) {
                self::eligible($payment, Money::cents($refund->requested_amount));
            }
            if ($action === 'process') {
                $amount = Money::cents($refund->requested_amount);
                $cash = $payment->payment_method === 'cash';
                if ($cash && ! CashService::confirmed($payment, $refund->id)) {
                    throw ValidationException::withMessages(['cash' => 'Cash return requires both participant acknowledgements or a documented admin reconciliation.']);
                }
                $oldNet = SettlementMath::net($payment);
                $refunded = Money::cents($payment->refunded_amount) + $amount;
                $allocation = SettlementMath::reversal($payment, $refunded);
                $deltas = [];
                foreach ($allocation as $field => $value) {
                    $previous = $field === 'provider_reversed' ? SettlementMath::providerReversed($payment) : Money::cents($payment->$field);
                    $deltas[$field] = $value - $previous;
                }
                $transaction = new RefundTransaction;
                $transaction->forceFill(['refund_request_id' => $refund->id, 'payment_id' => $payment->id, 'reference' => 'SIM-RFT-'.Str::ulid(), 'amount' => $refund->requested_amount,
                    'status' => 'simulated', 'executed_by' => $admin->id, 'executed_at' => now(), 'processing_kind' => $cash ? 'cash_return_acknowledged' : 'electronic_simulated',
                    'commission_adjustment' => Money::decimal($deltas['commission_reversed']), 'promotion_adjustment' => Money::decimal($deltas['promotion_reversed']), 'provider_adjustment' => Money::decimal($deltas['provider_reversed'])])->save();
                $payment->refunded_amount = Money::decimal($refunded);
                $payment->status = $refunded === SettlementMath::paid($payment) ? 'refunded' : 'partially_refunded';
                foreach ($allocation as $field => $value) {
                    $payment->$field = Money::decimal($value);
                }
                $payment->save();
                if (! $cash) {
                    $payout = ProviderPayout::where('payment_id', $payment->id)->lockForUpdate()->firstOrFail();
                    if (! in_array($payout->status, ['pending', 'cancelled'], true) || $payout->provider_id !== $payment->provider_id || Money::cents($payout->payout_amount) !== $oldNet) {
                        throw ValidationException::withMessages(['payout' => 'The settlement obligation is inconsistent. No simulated refund was executed.']);
                    }
                    $payout->payout_amount = Money::decimal(SettlementMath::net($payment));
                    if ($payout->payout_amount === '0.00' && $payout->status === 'pending') {
                        $payout->status = 'cancelled';
                        ManagementService::audit($admin, 'payout_status_changed', 'provider_payout', $payout->id, 'pending', 'cancelled', 'Simulation Only: full refund cancelled the unpaid payout obligation.');
                    }
                    $payout->save();
                    LedgerService::legs($payment, $transaction->reference, 'refund_transaction_id', $transaction->id,
                        ['provider_payable' => $deltas['provider_reversed'], 'commission_income' => $deltas['commission_reversed']],
                        ['simulated_cash' => $amount, 'promotion_expense' => $deltas['promotion_reversed']]);
                } else {
                    LedgerService::legs($payment, $transaction->reference, 'refund_transaction_id', $transaction->id,
                        ['commission_income' => $deltas['commission_reversed']], ['commission_receivable' => $deltas['commission_reversed']]);
                }
            }
            $refund->forceFill(['status' => $next, 'reviewed_by' => $admin->id, 'reviewed_at' => now(), 'decision_reason' => $data['reason']])->save();
            $event = ['review' => 'refund_under_review', 'approve' => 'refund_approved', 'reject' => 'refund_rejected', 'process' => 'refund_processed'][$action];
            ManagementService::audit($admin, $event, 'refund_request', $refund->id, $before, $next, $data['reason']);
            CommissionService::refresh($payment->task_assignment_id, $admin, $event);
        });
    }
}
