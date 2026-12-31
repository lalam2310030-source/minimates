<?php

namespace App\Features\ProviderVerification;

use App\Features\AdminManagement\ManagementService;
use App\Models\ProviderVerificationRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class VerificationService
{
    public function submit(User $provider, string $details, ?string $path): ProviderVerificationRequest
    {
        return DB::transaction(function () use ($provider, $details, $path) {
            $identity = User::lockForUpdate()->findOrFail($provider->id);
            abort_unless($identity->isProvider() && $identity->isActive(), 403);
            if ($identity->verificationRequests()->whereIn('status', ['pending', 'approved'])->exists()) {
                throw ValidationException::withMessages(['professional_details' => 'A pending or approved verification already exists.']);
            }
            $request = new ProviderVerificationRequest;
            $request->forceFill(['provider_id' => $identity->id, 'status' => 'pending', 'professional_details' => $details, 'evidence_path' => $path, 'submitted_at' => now()])->save();

            return $request;
        }, 3);
    }

    public function review(User $admin, int $id, bool $approve, array $data): void
    {
        ManagementService::authorize($admin);
        // Provider first serializes submissions, reviews and account suspension.
        $reference = ProviderVerificationRequest::findOrFail($id);
        ManagementService::transaction(function () use ($admin, $reference, $approve, $data) {
            $provider = User::lockForUpdate()->findOrFail($reference->provider_id);
            $request = ProviderVerificationRequest::lockForUpdate()->findOrFail($reference->id);
            abort_unless($provider->isProvider() && $provider->isActive(), 403, 'Only active providers are eligible for review.');
            ManagementService::expect($request->status, $data['expected_status']);
            ManagementService::expect($request->status, 'pending');
            $after = $approve ? 'approved' : 'rejected';
            $request->forceFill(['status' => $after, 'reviewed_by' => $admin->id, 'reviewed_at' => now(), 'decision_reason' => $data['reason']])->save();
            ManagementService::audit($admin, 'verification_'.$after, 'verification_request', $request->id, 'pending', $after, $data['reason']);
        });
    }
}
