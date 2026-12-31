<?php

namespace App\Features\ProviderVerification;

use App\Models\ProviderVerificationRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ProviderVerificationController
{
    public function index(Request $request)
    {
        $request->validate(['page' => ['nullable', 'integer', 'min:1', 'max:100000']]);

        return view('features.provider-verification.index', ['requests' => $request->user()->verificationRequests()->latest('id')->paginate(10),
            'canSubmit' => ! $request->user()->verificationRequests()->whereIn('status', ['pending', 'approved'])->exists(),
            'activePage' => 'verification', 'pageLabel' => 'Professional verification', 'feature' => 'admin-management']);
    }

    public function store(StoreVerificationRequest $request, VerificationService $service)
    {
        $path = $request->file('evidence')?->store('', 'verification');
        try {
            $service->submit($request->user(), $request->validated('professional_details'), $path);
        } catch (Throwable $exception) {
            if ($path) {
                Storage::disk('verification')->delete($path);
            }
            throw $exception;
        }

        return back()->with('status', 'Verification request submitted for review.');
    }

    public function evidence(Request $request, ProviderVerificationRequest $verification)
    {
        abort_unless($request->user()->isAdmin() || ($request->user()->isProvider() && $verification->provider_id === $request->user()->id), 403);
        abort_unless($verification->evidence_path && Storage::disk('verification')->exists($verification->evidence_path), 404);

        return Storage::disk('verification')->download($verification->evidence_path, 'professional-evidence.'.pathinfo($verification->evidence_path, PATHINFO_EXTENSION), ['Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff']);
    }
}
