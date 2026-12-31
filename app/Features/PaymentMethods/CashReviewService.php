<?php

namespace App\Features\PaymentMethods;

use App\Features\Disputes\DisputeService;
use App\Models\Dispute;
use App\Models\DisputeMessage;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class CashReviewService
{
    private static function marker(Payment $payment, ?int $refundId): string
    {
        return 'Cash reconciliation review: '.$payment->reference.' / '.CashService::scope($refundId);
    }

    public static function cases(Payment $payment, ?int $refundId = null): Builder
    {
        return Dispute::where('task_assignment_id', $payment->task_assignment_id)->whereHas('history', fn ($q) => $q->where('action', 'cash_position_disputed')->where('note', self::marker($payment, $refundId)));
    }

    // Caller holds the assignment/payment lock. Reuse the one open F8.2 service
    // case instead of creating competing financial cases or changing old outcomes.
    public static function open(Payment $payment, User $actor, ?int $refundId): void
    {
        $case = Dispute::where('task_assignment_id', $payment->task_assignment_id)->whereNotIn('status', ['resolved', 'dismissed'])->lockForUpdate()->first();
        $new = ! $case;
        if ($new) {
            $case = new Dispute;
            $case->forceFill(['reference' => 'MM-DSP-'.Str::upper((string) Str::ulid()), 'complainant_id' => $actor->id,
                'respondent_id' => $actor->id === $payment->customer_id ? $payment->provider_id : $payment->customer_id,
                'task_assignment_id' => $payment->task_assignment_id, 'category' => 'other', 'subject' => 'Cash '.($refundId ? 'return' : 'handover').' reconciliation: '.$payment->reference,
                'description' => 'A participant disputes the claimed cash '.($refundId ? 'return' : 'handover').'. Review both independent statements. MiniMates has not received or independently verified physical cash.',
                'status' => 'submitted', 'priority' => 'high', 'submitted_at' => now(), 'version' => 0])->save();
        }
        $message = new DisputeMessage;
        $message->forceFill(['dispute_id' => $case->id, 'author_id' => $actor->id, 'visibility' => 'shared',
            'message' => self::marker($payment, $refundId).'. The '.$actor->account_type.' disputes this claimed cash movement. No payment completion or commission settlement follows from this statement.'])->save();
        if (! $new) {
            $case->version++;
            $case->save();
        }
        DisputeService::history($case, $actor, 'cash_position_disputed', $new ? null : $case->status, $case->status, self::marker($payment, $refundId));
    }

    public static function recordDecision(Payment $payment, User $admin, ?int $refundId, string $reason): void
    {
        $case = self::cases($payment, $refundId)->latest('id')->lockForUpdate()->first();
        if (! $case || $case->isTerminal()) {
            return;
        }
        $message = new DisputeMessage;
        $message->forceFill(['dispute_id' => $case->id, 'author_id' => $admin->id, 'visibility' => 'internal',
            'message' => 'Separate cash reconciliation recorded for '.$payment->reference.'. Physical cash was not independently verified. Decision: '.$reason])->save();
        $case->version++;
        $case->save();
        DisputeService::history($case, $admin, 'cash_reconciliation_recorded', $case->status, $case->status, 'A separate reasoned cash reconciliation was recorded. Case resolution and commission settlement remain separate actions.');
    }
}
