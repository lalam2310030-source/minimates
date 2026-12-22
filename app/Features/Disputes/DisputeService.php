<?php

namespace App\Features\Disputes;

use App\Features\AdminManagement\ManagementService;
use App\Features\ProviderCommission\CommissionService;
use App\Models\Dispute;
use App\Models\DisputeEvidence;
use App\Models\DisputeMessage;
use App\Models\DisputeStatusHistory;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class DisputeService
{
    public function create(User $actor, array $data, ?UploadedFile $file = null): Dispute
    {
        $path = $file?->store('uploads', 'dispute-evidence');
        try {
            return ManagementService::transaction(function () use ($actor, $data, $file, &$path) {
                $identity = User::lockForUpdate()->findOrFail($actor->id);
                Gate::forUser($identity)->authorize('create', Dispute::class);
                $context = DisputeContext::resolve($identity, $data['service_type'], (int) $data['service_id'], true);
                $column = $context['booking_id'] ? 'booking_id' : 'task_assignment_id';
                if (Dispute::where($column, $context[$column])->whereNotIn('status', ['resolved', 'dismissed'])->exists()) {
                    throw ValidationException::withMessages(['service_id' => 'An open case already exists for this service. View My Disputes.']);
                }
                $dispute = new Dispute;
                $dispute->forceFill(['reference' => 'MM-DSP-'.Str::upper((string) Str::ulid()), 'complainant_id' => $identity->id,
                    'respondent_id' => $context['respondent_id'], 'booking_id' => $context['booking_id'], 'task_assignment_id' => $context['task_assignment_id'],
                    'category' => $data['category'], 'subject' => $data['subject'], 'description' => $data['description'], 'status' => 'submitted', 'priority' => 'normal', 'submitted_at' => now(), 'version' => 0])->save();
                self::history($dispute, $identity, 'case_submitted', null, 'submitted', 'Service complaint submitted.');
                if ($file) {
                    $this->saveEvidence($dispute, $identity, $file, $path);
                }
                if ($context['task_assignment_id']) {
                    CommissionService::refresh($context['task_assignment_id'], $identity, 'financial_dispute_opened');
                }

                return $dispute;
            });
        } catch (Throwable $exception) {
            if ($path) {
                Storage::disk('dispute-evidence')->delete($path);
            }
            throw $exception;
        }
    }

    public function respond(User $actor, int $id, array $data): void
    {
        ManagementService::transaction(function () use ($actor, $id, $data) {
            $identity = User::lockForUpdate()->findOrFail($actor->id);
            $dispute = Dispute::lockForUpdate()->findOrFail($id);
            Gate::forUser($identity)->authorize('respond', $dispute);
            self::expectVersion($dispute, (int) $data['expected_version']);
            $message = new DisputeMessage;
            $message->forceFill(['dispute_id' => $id, 'author_id' => $identity->id, 'message' => $data['message'], 'visibility' => 'shared'])->save();
            $before = $dispute->status;
            if ($before === 'awaiting_response' && $dispute->response_requested_from === $identity->id) {
                $dispute->status = 'under_review';
                $dispute->response_requested_from = null;
            }
            $dispute->version++;
            $dispute->save();
            self::history($dispute, $identity, 'participant_response', $before, $dispute->status, 'Participant response recorded.');
        });
    }

    public function upload(User $actor, int $id, int $version, UploadedFile $file): void
    {
        $path = $file->store('uploads', 'dispute-evidence');
        try {
            ManagementService::transaction(function () use ($actor, $id, $version, $file, &$path) {
                $identity = User::lockForUpdate()->findOrFail($actor->id);
                $dispute = Dispute::lockForUpdate()->findOrFail($id);
                Gate::forUser($identity)->authorize('uploadEvidence', $dispute);
                self::expectVersion($dispute, $version);
                if ($dispute->evidence()->count() >= 10) {
                    throw ValidationException::withMessages(['evidence' => 'This case already has the maximum of ten evidence files.']);
                }
                $this->saveEvidence($dispute, $identity, $file, $path);
                $dispute->version++;
                $dispute->save();
                self::history($dispute, $identity, 'evidence_uploaded', $dispute->status, $dispute->status, 'Private evidence submitted.');
            });
        } catch (Throwable $exception) {
            if ($path) {
                Storage::disk('dispute-evidence')->delete($path);
            }
            throw $exception;
        }
    }

    private function saveEvidence(Dispute $dispute, User $actor, UploadedFile $file, string $path): void
    {
        $evidence = new DisputeEvidence;
        $name = preg_replace('/[^\pL\pN ._-]/u', '_', basename(str_replace('\\', '/', $file->getClientOriginalName())));
        $evidence->forceFill(['dispute_id' => $dispute->id, 'uploaded_by' => $actor->id, 'original_name' => Str::limit($name ?: 'Evidence', 140, ''),
            'storage_path' => $path, 'mime_type' => $file->getMimeType(), 'file_size' => $file->getSize()])->save();
    }

    public static function expectVersion(Dispute $dispute, int $version): void
    {
        if ($dispute->version !== $version) {
            throw ValidationException::withMessages(['state' => 'This case changed. Refresh and review the latest activity before submitting.']);
        }
    }

    public static function history(Dispute $dispute, User $actor, string $action, ?string $before, string $after, string $note): void
    {
        $history = new DisputeStatusHistory;
        $history->forceFill(['dispute_id' => $dispute->id, 'actor_id' => $actor->id, 'action' => $action, 'old_status' => $before, 'new_status' => $after, 'note' => $note])->save();
    }
}
