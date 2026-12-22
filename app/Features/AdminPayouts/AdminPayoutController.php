<?php

namespace App\Features\AdminPayouts;

use App\Features\AdminDashboard\AdminFilters;
use App\Features\Refunds\FinancialDecisionRequest;
use App\Models\AdminAuditLog;
use App\Models\ProviderPayout;
use Illuminate\Http\Request;

class AdminPayoutController
{
    public function index(Request $request)
    {
        $statuses = ['pending', 'processed', 'cancelled'];
        $filters = AdminFilters::read($request, $statuses);
        $query = ProviderPayout::with(['provider', 'assignment.post', 'payment']);
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if ($term = AdminFilters::term($filters)) {
            $query->where(function ($q) use ($term) {
                $q->whereRaw("reference LIKE ? ESCAPE '!'", [$term])->orWhereHas('provider', fn ($u) => AdminFilters::search($u, ['name', 'email'], $term));
            });
        }

        return view('features.admin-payouts.index', ['payouts' => AdminFilters::apply($query, $filters)->paginate(20)->withQueryString(), 'statuses' => $statuses]);
    }

    public function show(Request $request, ProviderPayout $payout)
    {
        $request->validate(['page' => ['nullable', 'integer', 'min:1', 'max:100000']]);
        $payout->load(['provider', 'assignment.post', 'payment', 'processor']);

        return view('features.admin-payouts.show', ['payout' => $payout, 'hold' => PayoutService::holdReason($payout), 'admin' => true,
            'logs' => AdminAuditLog::with('admin')->where('target_type', 'provider_payout')->where('target_id', $payout->id)->latest('id')->paginate(15)]);
    }

    public function process(FinancialDecisionRequest $request, ProviderPayout $payout, PayoutService $service)
    {
        $service->process($request->user(), $payout->id, $request->validated());

        return back()->with('status', 'Simulation Only: payout accounting recorded. No real funds were sent.');
    }
}
