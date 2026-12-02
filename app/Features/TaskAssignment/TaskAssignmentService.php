<?php

namespace App\Features\TaskAssignment;

use App\Models\BiddingPost;
use App\Models\TaskAssignment;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class TaskAssignmentService
{
    public function acknowledge(User $provider, int $assignmentId): TaskAssignment
    {
        abort_unless($provider->account_type === 'provider', 403);
        $reference = TaskAssignment::findOrFail($assignmentId);
        Gate::forUser($provider)->authorize('acknowledge', $reference);

        try {
            return DB::transaction(function () use ($provider, $reference) {
                // Same order as F3/F4: task, bid, provider, then assignment.
                $post = BiddingPost::lockForUpdate()->findOrFail($reference->post_id);
                $bid = $post->bids()->lockForUpdate()->findOrFail($reference->accepted_bid_id);
                $identity = User::lockForUpdate()->findOrFail($provider->id);
                $assignment = TaskAssignment::lockForUpdate()->findOrFail($reference->id);
                Gate::forUser($identity)->authorize('acknowledge', $assignment);
                $assignment->setRelation('post', $post)->setRelation('acceptedBid', $bid)->setRelation('provider', $identity);

                // The database's unique task and composite bid constraints remain authoritative.
                if ($assignment->post_id !== $post->id || $assignment->accepted_bid_id !== $bid->id
                    || $bid->provider_id !== $identity->id || $bid->post_id !== $post->id
                    || $post->status !== 'closed' || $bid->status !== 'submitted'
                    || $post->customer?->account_type !== 'customer') {
                    throw ValidationException::withMessages(['assignment' => 'The winning selection is no longer eligible.']);
                }
                if ($assignment->status === 'acknowledged' && $assignment->acknowledged_at !== null) {
                    return $assignment;
                }
                if (! $assignment->canAcknowledge()) {
                    throw ValidationException::withMessages(['assignment' => 'This assignment cannot be acknowledged in its current state.']);
                }
                $assignment->forceFill(['status' => 'acknowledged', 'acknowledged_at' => now()])->save();
                $assignment->statusHistory()->create([
                    'actor_id' => $identity->id, 'action' => 'assignment_acknowledged',
                    'old_status' => 'selected', 'new_status' => 'acknowledged',
                ]);

                return $assignment;
            }, 3);
        } catch (QueryException $exception) {
            if (in_array($exception->errorInfo[0] ?? '', ['40001'], true)
                || in_array($exception->errorInfo[1] ?? 0, [1205, 1213], true)) {
                throw ValidationException::withMessages(['assignment' => 'The assignment changed. Refresh and try again.']);
            }
            throw $exception;
        }
    }
}
