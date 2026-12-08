<?php

namespace App\Features\TaskProgress;

use App\Features\ProviderCommission\CommissionService;
use App\Models\BiddingPost;
use App\Models\TaskAssignment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class TaskProgressService
{
    public const TRANSITIONS = [
        'start' => ['acknowledged', 'in_progress', 'work_started'],
        'addProgress' => ['in_progress', 'in_progress', 'progress_submitted'],
        'submitCompletion' => ['in_progress', 'completion_submitted', 'completion_submitted'],
        'confirmCompletion' => ['completion_submitted', 'completed', 'completion_confirmed'],
        'requestRevision' => ['completion_submitted', 'in_progress', 'correction_requested'],
    ];

    public function perform(User $actor, int $id, string $action, int $version, ?string $note = null): TaskAssignment
    {
        abort_unless(isset(self::TRANSITIONS[$action]), 404);
        $reference = TaskAssignment::findOrFail($id);
        Gate::forUser($actor)->authorize($action, $reference);

        return DB::transaction(function () use ($actor, $reference, $action, $version, $note) {
            // Match F3/F4/F5 lock ordering. Re-read identities and selection under locks.
            $post = BiddingPost::lockForUpdate()->findOrFail($reference->post_id);
            $bid = $post->bids()->lockForUpdate()->findOrFail($reference->accepted_bid_id);
            $provider = User::lockForUpdate()->findOrFail($reference->provider_id);
            $customer = User::lockForUpdate()->findOrFail($post->customer_id);
            $assignment = TaskAssignment::lockForUpdate()->findOrFail($reference->id);
            $post->setRelation('customer', $customer);
            $assignment->setRelation('post', $post)->setRelation('acceptedBid', $bid)->setRelation('provider', $provider);
            $identity = $actor->id === $provider->id ? $provider : $customer;
            abort_unless($identity->id === $actor->id, 403);
            Gate::forUser($identity)->authorize($action, $assignment);

            if ($post->status !== 'closed' || $bid->status !== 'submitted'
                || $provider->account_type !== 'provider' || $customer->account_type !== 'customer'
                || $assignment->post_id !== $post->id || $assignment->accepted_bid_id !== $bid->id
                || $assignment->provider_id !== $provider->id || $bid->provider_id !== $provider->id
                || $bid->post_id !== $post->id || $assignment->acknowledged_at === null || $assignment->completed_at !== null) {
                throw ValidationException::withMessages(['assignment' => 'This assignment is no longer eligible for progress actions.']);
            }
            [$from, $to, $event] = self::TRANSITIONS[$action];
            // Version checks also prevent a stale confirmation from approving a later resubmission.
            if ($assignment->progress_version !== $version || $assignment->status !== $from) {
                throw ValidationException::withMessages(['assignment' => 'The assignment changed or this action is unavailable. Refresh and review its current progress.']);
            }
            if ($action !== 'start' && $assignment->started_at === null) {
                throw ValidationException::withMessages(['assignment' => 'Work must be started before this action.']);
            }
            if (in_array($action, ['confirmCompletion', 'requestRevision'], true) && $assignment->completion_submitted_at === null) {
                throw ValidationException::withMessages(['assignment' => 'No pending completion submission is available.']);
            }
            if (in_array($action, ['addProgress', 'submitCompletion', 'requestRevision'], true)) {
                $note = is_string($note) ? trim($note) : $note;
                Validator::make(['note' => $note], ['note' => ['required', 'string', 'min:10', 'max:5000', 'regex:/[^\s\p{Z}\x{200B}\x{FEFF}]/u']])->validate();
            } else {
                $note = null;
            }
            $update = $action === 'addProgress' ? $assignment->progressUpdates()->create([
                'provider_id' => $provider->id, 'message' => $note,
            ]) : null;
            $assignment->status = $to;
            $assignment->progress_version++;
            if ($action === 'start') {
                $assignment->started_at ??= now();
            } elseif ($action === 'submitCompletion') {
                $assignment->completion_submitted_at = now();
            } elseif ($action === 'requestRevision') {
                $assignment->completion_submitted_at = null;
            } elseif ($action === 'confirmCompletion') {
                $assignment->completed_at = now();
            }
            $assignment->save();
            $assignment->statusHistory()->create([
                'actor_id' => $identity->id, 'action' => $event, 'old_status' => $from, 'new_status' => $to,
                'note' => $update ? null : $note, 'task_progress_update_id' => $update?->id,
            ]);

            if ($action === 'confirmCompletion') {
                CommissionService::syncLocked($assignment, $identity, 'work_completion_confirmed');
            }

            return $assignment;
        }, 3);
    }
}
