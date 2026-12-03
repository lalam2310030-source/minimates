<?php

namespace App\Features\AdminPayouts;

use App\Features\AdminManagement\ManagementService;
use App\Features\Payments\FinanceLocks;
use App\Features\Payments\LedgerService;
use App\Features\Payments\Money;
use App\Features\Payments\SettlementMath;
use App\Features\ProviderCommission\CommissionService;
use App\Features\Refunds\RefundService;
use App\Models\Dispute;
use App\Models\ProviderPayout;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class PayoutService
{
    public static function holdReason(ProviderPayout $payout, bool $locked = false): ?string
    {
        $payment = $payout->payment;
        if ($payout->status !== 'pending') {
            return 'This payout is already processed or cancelled.';
        }
        if (! in_array($payment->status, ['paid', 'partially_refunded'], true) || RefundService::available($payment) <= 0) {
            return 'No simulated collected balance is available.';
        }
        if (! $payout->provider?->isActive()) {
            return 'Provider account access is suspended.';
        }
        if (SettlementMath::net($payment) > RefundService::available($payment)) {
            return 'The platform-funded offer exceeds retained commission. Additional simulated subsidy funding must be reconciled before payout; provider entitlement is preserved.';
        }
        $refunds = $payment->refunds()->whereIn('status', ['submitted', 'under_review', 'approved']);
        if ($locked ? $refunds->lockForUpdate()->first() !== null : $refunds->exists()) {
            return 'An unresolved refund request holds settlement.';
        }
        $disputes = Dispute::where('task_assignment_id', $payment->task_assignment_id)->holdingSettlement();
        if ($locked ? $disputes->lockForUpdate()->first() !== null : $disputes->exists()) {
            return 'An open service dispute holds settlement.';
        }

        return null;
    }

    public function process(User $admin, int $id, array $data): void
    {
        ManagementService::authorize($admin);
        $reference = ProviderPayout::findOrFail($id);
        ManagementService::transaction(function () use ($admin, $reference, $data) {
            $provider = User::lockForUpdate()->findOrFail($reference->provider_id);
            $payment = FinanceLocks::payment($reference->payment_id);
            $payout = ProviderPayout::lockForUpdate()->findOrFail($reference->id);
            $payout->setRelation('payment', $payment)->setRelation('provider', $provider);
            ManagementService::expect($payout->status, $data['expected_status']);
            $hold = self::holdReason($payout, true);
            if ($hold) {
                throw ValidationException::withMessages(['payout' => $hold]);
            }
            $amount = SettlementMath::net($payment);
            if ($payment->payment_method === 'cash' || $amount <= 0 || $payout->provider_id !== $payment->provider_id || $payout->task_assignment_id !== $payment->task_assignment_id || Money::cents($payout->gross_amount) !== Money::cents($payment->amount) || Money::cents($payout->platform_fee) !== SettlementMath::commission($payment) || Money::cents($payout->payout_amount) !== $amount) {
                throw ValidationException::withMessages(['payout' => 'Settlement identity or amount is inconsistent.']);
            }
            $payout->forceFill(['status' => 'processed', 'processed_by' => $admin->id, 'processed_at' => now()])->save();
            LedgerService::post($payment, $payout->reference, 'provider_payout_id', $payout->id, $amount, false);
            ManagementService::audit($admin, 'payout_recorded', 'provider_payout', $payout->id, 'pending', 'processed', $data['reason']);
            CommissionService::refresh($payment->task_assignment_id, $admin, 'provider_payout_recorded');
        });
    }
}
