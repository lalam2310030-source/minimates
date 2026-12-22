<?php

namespace App\Features\Disputes;

use App\Features\AdminDashboard\AdminFilters;
use App\Models\Dispute;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class DisputeController
{
    public function index(Request $request)
    {
        Gate::authorize('viewAny', Dispute::class);
        $statuses = Dispute::STATUSES;
        $filters = AdminFilters::read($request, $statuses);
        $query = Dispute::forParticipant($request->user())->with(['booking', 'assignment.post']);
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if ($term = AdminFilters::term($filters)) {
            AdminFilters::search($query, ['reference', 'subject'], $term);
        }

        return view('features.disputes.index', ['disputes' => AdminFilters::apply($query, $filters)->paginate(15)->withQueryString(), 'statuses' => $statuses] + $this->layout($request));
    }

    public function create(Request $request)
    {
        Gate::authorize('create', Dispute::class);
        $data = $request->validate(['service_type' => ['required', Rule::in(['booking', 'assignment'])], 'service_id' => ['required', 'integer', 'min:1']]);
        $context = DisputeContext::resolve($request->user(), $data['service_type'], (int) $data['service_id']);

        return view('features.disputes.create', compact('data', 'context') + $this->layout($request));
    }

    public function store(StoreDisputeRequest $request, DisputeService $service)
    {
        $dispute = $service->create($request->user(), $request->validated(), $request->file('evidence'));

        return redirect()->route('disputes.show', $dispute->id)->with('status', 'Your service case has been submitted. No automatic task or financial action is taken.');
    }

    public function show(Request $request, Dispute $dispute)
    {
        Gate::authorize('view', $dispute);

        return view('features.disputes.show', DisputeView::data($request, $dispute) + $this->layout($request));
    }

    private function layout(Request $request): array
    {
        return ['workspaceLayout' => $request->user()->isProvider() ? 'layouts.provider' : 'layouts.customer', 'activePage' => 'disputes', 'pageLabel' => 'My Disputes', 'feature' => 'disputes'];
    }
}
