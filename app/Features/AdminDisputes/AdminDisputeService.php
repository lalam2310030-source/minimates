<?php

namespace App\Features\AdminDisputes;

use App\Features\AdminManagement\ManagementService;
use App\Features\Disputes\DisputeService;
use App\Features\ProviderCommission\CommissionService;
use App\Models\Dispute;
use App\Models\DisputeMessage;
use App\Models\TaskAssignment;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class AdminDisputeService
{
    public function act(User $admin, int $id, string $action, array $data): void
    {
        ManagementService::authorize($admin);
        $reference = Dispute::findOrFail($id);
        ManagementService::transaction(function () use ($admin, $id, $action, $data, $reference) {
            if ($reference->task_assignment_id) {
                TaskAssignment::lockForUpdate()->findOrFail($reference->task_assignment_id);
            }
            $dispute = Dispute::lockForUpdate()->findOrFail($id);
            Gate::forUser($admin)->authorize(in_array($action, ['resolve', 'dismiss', 'escalate'], true) ? $action : 'investigate', $dispute);
            DisputeService::expectVersion($dispute, (int) $data['expected_version']);
            $before = $dispute->status;
            if ($action === 'note') {
                if ($dispute->isTerminal()) {
                    throw ValidationException::withMessages(['state' => 'Closed cases do not accept new investigation notes.']);
                }
                $note = new DisputeMessage;
                $note->forceFill(['dispute_id' => $id, 'author_id' => $admin->id, 'message' => $data['reason'], 'visibility' => 'internal'])->save();
                $summary = 'Internal investigation note added.';
            } else {
                if (! in_array($before, Dispute::TRANSITIONS[$action] ?? [], true)) {
                    throw ValidationException::withMessages(['state' => 'This transition is unavailable for the current case status.']);
                }
                $next = ['review' => 'under_review', 'request-response' => 'awaiting_response', 'decision-pending' => 'decision_pending', 'resolve' => 'resolved', 'dismiss' => 'dismissed', 'escalate' => 'escalated'][$action];
                $dispute->response_requested_from = null;
                if ($action === 'request-response') {
                    $party = ($data['response_party'] ?? '') === 'complainant' ? $dispute->complainant_id : $dispute->respondent_id;
                    if (! $party) {
                        throw ValidationException::withMessages(['response_party' => 'This platform booking complaint has no authenticated respondent. Request the complainant instead.']);
                    }
                    $dispute->response_requested_from = $party;
                }
                $dispute->status = $next;
                $dispute->assigned_admin_id = $admin->id;
                if (! empty($data['priority'])) {
                    $dispute->priority = $data['priority'];
                }
                if (in_array($next, ['resolved', 'dismissed'], true)) {
                    $dispute->resolution_type = $data['outcome'];
                    $dispute->resolution_note = $data['reason'];
                    $dispute->resolved_at = now();
                }
                $summary = $data['reason'];
            }
            $dispute->version++;
            $dispute->save();
            $event = 'dispute_'.str_replace('-', '_', $action);
            DisputeService::history($dispute, $admin, $event, $before, $dispute->status, $summary);
            ManagementService::audit($admin, $event, 'dispute', $id, $before, $dispute->status, $summary);
            if ($dispute->task_assignment_id) {
                CommissionService::refresh($dispute->task_assignment_id, $admin, $event);
            }
        });
    }
}
