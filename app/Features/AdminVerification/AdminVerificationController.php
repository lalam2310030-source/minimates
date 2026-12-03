<?php

namespace App\Features\AdminVerification;

use App\Features\AdminDashboard\AdminFilters;
use App\Features\AdminManagement\ManagementRequest;
use App\Features\ProviderVerification\VerificationService;
use App\Models\ProviderVerificationRequest;
use Illuminate\Http\Request;

class AdminVerificationController
{
    public function index(Request $request)
    {
        $statuses = ['pending', 'approved', 'rejected'];
        $filters = AdminFilters::read($request, $statuses);
        $query = ProviderVerificationRequest::with(['provider', 'reviewer']);
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if ($term = AdminFilters::term($filters)) {
            $query->whereHas('provider', fn ($q) => AdminFilters::search($q, ['name', 'email'], $term));
        }

        return view('features.admin-verification.index', ['requests' => AdminFilters::apply($query, $filters)->paginate(20)->withQueryString(), 'statuses' => $statuses]);
    }

    public function show(ProviderVerificationRequest $verification)
    {
        return view('features.admin-verification.show', ['verification' => $verification->load(['provider', 'reviewer'])]);
    }

    public function review(ManagementRequest $request, ProviderVerificationRequest $verification, VerificationService $service)
    {
        $service->review($request->user(), $verification->id, $request->route('reviewAction') === 'approve', $request->validated());

        return back()->with('status', 'Verification decision recorded.');
    }
}
