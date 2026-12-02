<?php

namespace App\Features\TaskAssignment;

use App\Models\TaskAssignment;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ProviderAssignmentController
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
            'status' => ['nullable', Rule::in(['selected', 'acknowledged', 'in_progress', 'completion_submitted', 'completed'])],
            'category' => ['nullable', Rule::in(array_keys(config('tasks.categories')))],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ]);
        $query = $request->user()->selections()->with('post', 'acceptedBid');
        if ($filters['status'] ?? null) {
            $query->where('status', $filters['status']);
        }
        if ($filters['category'] ?? null) {
            $query->whereHas('post', fn ($q) => $q->where('category', $filters['category']));
        }
        if ($filters['search'] ?? null) {
            $query->whereHas('post', fn ($q) => $q->where('title', 'like', '%'.addcslashes($filters['search'], '\\%_').'%'));
        }

        return view('features.task-assignment.provider-index', [
            'assignments' => $query->latest('selected_at')->latest('id')->paginate(10)->withQueryString(),
            'stats' => [
                'Total Assignments' => $request->user()->selections()->count(),
                'Awaiting Acknowledgement' => $request->user()->selections()->where('status', 'selected')->count(),
                'Acknowledged Assignments' => $request->user()->selections()->where('status', 'acknowledged')->count(),
            ],
            'filters' => $filters, 'categories' => config('tasks.categories'),
        ] + $this->page());
    }

    public function show(Request $request, int $assignment): View
    {
        $assignment = TaskAssignment::with('post.customer:id,name,account_type', 'acceptedBid', 'provider:id,name,account_type')->findOrFail($assignment);
        Gate::authorize('viewAsProvider', $assignment);

        return view('features.task-assignment.provider-show', compact('assignment') + $this->page());
    }

    public function acknowledge(AcknowledgeAssignmentRequest $request, int $assignment, TaskAssignmentService $service): RedirectResponse
    {
        $result = $service->acknowledge($request->user(), $assignment);

        return redirect()->route('provider.assignments.show', $result->id)->with('status', 'Assignment acknowledged. Your receipt is recorded; work progress will be managed separately.');
    }

    private function page(): array
    {
        return ['feature' => 'task-assignment', 'activePage' => 'assignments', 'pageLabel' => 'My Assignments'];
    }
}
