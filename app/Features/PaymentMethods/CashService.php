<?php

namespace App\Features\PaymentMethods;

use App\Features\AdminManagement\ManagementService;
use App\Features\Payments\FinanceLocks;
use App\Features\Payments\LedgerService;
use App\Features\Payments\Money;
use App\Features\Payments\SettlementMath;
use App\Features\ProviderCommission\CommissionService;
use App\Models\CashPaymentConfirmation;
use App\Models\CashReconciliation;
use App\Models\CommissionSettlement;
use App\Models\Dispute;
use App\Models\Payment;
use App\Models\PaymentTransaction;
use App\Models\RefundRequest;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CashService
{
    public function arrange(User $actor, int $id): void
    {
        ManagementService::transaction(function () use ($actor, $id) {
            $actor = User::lockForUpdate()->findOrFail($actor->id);
            $payment = FinanceLocks::payment($id);
            Gate::forUser($actor)->authorize('pay', $payment);
            if ($payment->status === 'pending_cash_confirmation' && $payment->payment_method === 'cash') {
                return;
            }
            if (! in_array($payment->status, ['pending', 'failed'], true)) {
                throw ValidationException::withMessages(['payment' => 'This obligation cannot start another payment arrangement.']);
            }
            $payment->forceFill(['payment_method' => 'cash', 'status' => 'pending_cash_confirmation'])->save();
            CommissionService::refresh($payment->task_assignment_id, $actor, 'cash_arrangement_recorded');
        });
    }

    public static function scope(?int $refund): string
    {
        return $refund ? 'refund:'.$refund : 'handover';
    }

    public static function confirmed(Payment $payment, ?int $refund = null): bool
    {
        $scope = self::scope($refund);
        if (CashReconciliation::where('payment_id', $payment->id)->where('scope', $scope)->lockForUpdate()->first()) {
            return true;
        }
        $records = CashPaymentConfirmation::where('payment_id', $payment->id)->where('scope', $scope)->lockForUpdate()->get();

        return $records->count() === 2 && $records->every(fn ($r) => $r->position === 'acknowledged');
    }

    public function acknowledge(User $actor, int $id, array $data, ?int $refundId = null): void
    {
        ManagementService::transaction(function () use ($actor, $id, $data, $refundId) {
            $actor = User::lockForUpdate()->findOrFail($actor->id);
            $payment = FinanceLocks::payment($id);
            abort_unless($actor->isActive() && (($actor->account_type === 'customer' && $actor->id === $payment->customer_id) || ($actor->account_type === 'provider' && $actor->id === $payment->provider_id)), 403);
            $party = $actor->account_type;
            $scope = self::scope($refundId);
            $key = strtolower($data['idempotency_key']);
            $existing = CashPaymentConfirmation::where('idempotency_key', $key)->lockForUpdate()->first();
            if ($existing && $existing->payment_id === $id && $existing->scope === $scope && $existing->actor_id === $actor->id && $existing->position === $data['position']) {
                return;
            }
            if ($existing || $payment->payment_method !== 'cash' || CashPaymentConfirmation::where('payment_id', $id)->where('scope', $scope)->where('party', $party)->lockForUpdate()->first()) {
                throw ValidationException::withMessages(['cash' => 'This acknowledgement is unavailable or has already been recorded.']);
            }
            if ($refundId) {
                RefundRequest::where('payment_id', $id)->where('status', 'approved')->lockForUpdate()->findOrFail($refundId);
            } elseif ($payment->status !== 'pending_cash_confirmation') {
                throw ValidationException::withMessages(['cash' => 'This cash arrangement is no longer awaiting acknowledgement.']);
            }
            if (! in_array($data['position'], ['acknowledged', 'disputed'], true)) {
                throw ValidationException::withMessages(['position' => 'Choose acknowledged or disputed.']);
            }
            $confirmation = new CashPaymentConfirmation;
            $confirmation->forceFill(['payment_id' => $id, 'refund_request_id' => $refundId, 'scope' => $scope, 'party' => $party, 'actor_id' => $actor->id, 'position' => $data['position'], 'idempotency_key' => $key])->save();
            if ($data['position'] === 'disputed') {
                CashReviewService::open($payment, $actor, $refundId);
            }
            if (! $refundId && self::confirmed($payment)) {
                self::complete($payment);
            }
            CommissionService::refresh($payment->task_assignment_id, $actor, 'cash_statement_recorded');
        });
    }

    private static function complete(Payment $payment): void
    {
        $transaction = new PaymentTransaction;
        $transaction->forceFill(['payment_id' => $payment->id, 'reference' => 'SIM-CASH-'.Str::ulid(), 'idempotency_key' => (string) Str::uuid(), 'amount' => $payment->amount, 'outcome' => 'succeeded', 'payment_method' => 'cash', 'discount_amount' => '0.00', 'processed_at' => now()])->save();
        $payment->forceFill(['status' => 'cash_acknowledged', 'paid_at' => now()])->save();
        LedgerService::collection($payment, $transaction);
    }

    public function reconcile(User $admin, int $id, array $data, ?int $refundId = null): void
    {
        ManagementService::authorize($admin);
        ManagementService::transaction(function () use ($admin, $id, $data, $refundId) {
            $payment = FinanceLocks::payment($id);
            $scope = self::scope($refundId);
            if ($payment->payment_method !== 'cash' || CashReconciliation::where('payment_id', $id)->where('scope', $scope)->lockForUpdate()->first()) {
                throw ValidationException::withMessages(['cash' => 'This cash reconciliation is unavailable or already recorded.']);
            }
            if ($refundId) {
                $refund = RefundRequest::where('payment_id', $id)->where('status', 'approved')->lockForUpdate()->findOrFail($refundId);
                ManagementService::expect($refund->status, $data['expected_status']);
            } elseif ($payment->status !== 'pending_cash_confirmation') {
                throw ValidationException::withMessages(['cash' => 'Only a pending cash arrangement can be reconciled.']);
            }
            if (! $refundId) {
                ManagementService::expect($payment->status, $data['expected_status']);
            }
            $record = new CashReconciliation;
            $record->forceFill(['payment_id' => $id, 'refund_request_id' => $refundId, 'scope' => $scope, 'admin_id' => $admin->id, 'reason' => $data['reason']])->save();
            $before = $payment->status;
            if (! $refundId) {
                self::complete($payment);
            }
            ManagementService::audit($admin, 'cash_reconciled', 'payment', $id, $before, $payment->status, $data['reason']);
            CashReviewService::recordDecision($payment, $admin, $refundId, $data['reason']);
            CommissionService::refresh($payment->task_assignment_id, $admin, 'cash_reconciliation_recorded');
        });
    }

    public function settle(User $admin, int $id, array $data): void
    {
        ManagementService::authorize($admin);
        $reference = Payment::findOrFail($id);
        ManagementService::transaction(function () use ($admin, $id, $data, $reference) {
            $provider = User::lockForUpdate()->findOrFail($reference->provider_id);
            $payment = FinanceLocks::payment($id);
            ManagementService::expect($payment->status, $data['expected_status']);
            if ($payment->payment_method !== 'cash' || ! in_array($payment->status, ['cash_acknowledged', 'partially_refunded'], true)
                || $payment->commissionSettlement()->lockForUpdate()->first() || $payment->refunds()->whereIn('status', ['submitted', 'under_review', 'approved'])->lockForUpdate()->first()
                || Dispute::where('task_assignment_id', $payment->task_assignment_id)->holdingSettlement()->lockForUpdate()->first()
                || ! $provider->isActive()) {
                throw ValidationException::withMessages(['commission' => 'Commission settlement is blocked by state, hold, account or previous settlement.']);
            }
            $amount = SettlementMath::commission($payment) - Money::cents($payment->commission_reversed);
            if ($amount <= 0) {
                throw ValidationException::withMessages(['commission' => 'No outstanding commission is available.']);
            }
            $settlement = new CommissionSettlement;
            $settlement->forceFill(['payment_id' => $id, 'reference' => 'SIM-COM-'.Str::ulid(), 'amount' => Money::decimal($amount), 'admin_id' => $admin->id, 'reason' => $data['reason']])->save();
            LedgerService::legs($payment, $settlement->reference, 'commission_settlement_id', $settlement->id, ['simulated_cash' => $amount], ['commission_receivable' => $amount]);
            ManagementService::audit($admin, 'commission_settled_simulated', 'payment', $id, 'outstanding', 'simulated_settled', $data['reason']);
            CommissionService::refresh($payment->task_assignment_id, $admin, 'admin_simulated_settlement_recorded');
        });
    }
}
