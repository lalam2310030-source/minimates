<?php

namespace App\Features\ProviderCommission;

use App\Features\AdminDashboard\AdminFilters;
use App\Models\ProviderCommissionObligation;
use App\Models\ProviderCommissionPayment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class CommissionController
{
    public function index(Request $request)
    {
        $filters = AdminFilters::read($request, ProviderCommissionObligation::STATUSES);
        $query = ProviderCommissionObligation::where('provider_id', $request->user()->id)->with('assignment.post', 'payment');
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if ($term = AdminFilters::term($filters)) {
            AdminFilters::search($query, ['reference'], $term);
        }

        return view('features.provider-commission.index', ['obligations' => AdminFilters::apply($query, $filters)->paginate(15)->withQueryString(), 'statuses' => ProviderCommissionObligation::STATUSES, 'feature' => 'provider-commission', 'activePage' => 'commissions', 'pageLabel' => 'Provider commission']);
    }

    public function show(Request $request, ProviderCommissionObligation $obligation)
    {
        Gate::authorize('pay', $obligation);
        $request->validate(['attempts_page' => ['nullable', 'integer', 'min:1', 'max:100000'], 'history_page' => ['nullable', 'integer', 'min:1', 'max:100000']]);

        return view('features.provider-commission.show', ['obligation' => $obligation->load(['assignment.post', 'provider', 'payment']),
            'attempts' => $obligation->attempts()->latest('id')->paginate(10, ['*'], 'attempts_page')->withQueryString(),
            'history' => $obligation->history()->latest('id')->paginate(15, ['*'], 'history_page')->withQueryString(),
            'key' => (string) Str::uuid(), 'feature' => 'provider-commission', 'activePage' => 'commissions', 'pageLabel' => 'Commission checkout / receipt']);
    }

    public function initiate(CommissionCheckoutRequest $request, ProviderCommissionObligation $obligation, CommissionPaymentService $service)
    {
        $attempt = $service->initiate($request->user(), $obligation->id, $request->validated('method'), $request->validated('idempotency_key'));

        return redirect()->route('provider.commissions.attempt', [$obligation->id, $attempt->id])->with('status', 'Commission payment initiated only. A separate server simulation result is required before settlement.');
    }

    public function attempt(Request $request, ProviderCommissionObligation $obligation, ProviderCommissionPayment $attempt)
    {
        Gate::authorize('pay', $obligation);
        abort_unless($attempt->obligation_id === $obligation->id && $attempt->provider_id === $request->user()->id, 404);

        return view('features.provider-commission.attempt', ['obligation' => $obligation->load('assignment.post', 'payment'), 'attempt' => $attempt, 'feature' => 'provider-commission', 'activePage' => 'commissions', 'pageLabel' => 'Commission simulation result']);
    }

    public function verify(CommissionVerifyRequest $request, ProviderCommissionObligation $obligation, ProviderCommissionPayment $attempt, CommissionPaymentService $service)
    {
        $service->verify($request->user(), $obligation->id, $attempt->id, $request->route('commissionResult') === 'success');

        return redirect()->route('provider.commissions.show', $obligation->id)->with('status', 'Server simulation result recorded. No actual bank or wallet money was received.');
    }
}
