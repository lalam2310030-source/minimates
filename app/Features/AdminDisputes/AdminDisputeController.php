<?php

namespace App\Features\AdminDisputes;

use App\Features\AdminDashboard\AdminFilters;
use App\Features\Disputes\DisputeView;
use App\Models\Dispute;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class AdminDisputeController
{
    public function index(Request $request)
    {
        $statuses = Dispute::STATUSES;
        $filters = AdminFilters::read($request, $statuses, ['priority' => ['nullable', Rule::in(['normal', 'high', 'urgent'])]]);
        $query = Dispute::with(['complainant:id,name', 'respondent:id,name', 'booking', 'assignment.post']);
        foreach (['status', 'priority'] as $key) {
            if (! empty($filters[$key])) {
                $query->where($key, $filters[$key]);
            }
        }
        if ($term = AdminFilters::term($filters)) {
            $query->where(function ($q) use ($term) {
                AdminFilters::search($q, ['reference', 'subject'], $term);
                $q->orWhereHas('complainant', fn ($user) => AdminFilters::search($user, ['name', 'email'], $term))
                    ->orWhereHas('respondent', fn ($user) => AdminFilters::search($user, ['name', 'email'], $term));
            });
        }

        return view('features.admin-disputes.index', ['disputes' => AdminFilters::apply($query, $filters, 'submitted_at')->paginate(20)->withQueryString(), 'statuses' => $statuses]);
    }

    public function show(Request $request, Dispute $dispute)
    {
        Gate::authorize('investigate', $dispute);

        return view('features.admin-disputes.show', DisputeView::data($request, $dispute, true));
    }

    public function update(ResolveDisputeRequest $request, Dispute $dispute, AdminDisputeService $service)
    {
        $service->act($request->user(), $dispute->id, $request->route('caseAction'), $request->validated());

        return back()->with('status', 'Case decision recorded. Original service and financial records are unchanged.');
    }
}
