<?php

namespace App\Features\AdminAssignments;

use App\Features\AdminDashboard\AdminFilters;
use App\Models\TaskAssignment;
use Illuminate\Http\Request;

class AdminAssignmentController
{
    public function index(Request $request)
    {
        $statuses = ['selected', 'acknowledged', 'in_progress', 'completion_submitted', 'completed'];
        $filters = AdminFilters::read($request, $statuses);
        $query = TaskAssignment::with(['post.customer', 'provider', 'acceptedBid']);
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if ($term = AdminFilters::term($filters)) {
            $query->where(function ($q) use ($term) {
                foreach (['provider', 'post.customer'] as $relation) {
                    $q->orWhereHas($relation, function ($user) use ($term) {
                        AdminFilters::search($user, ['name', 'email'], $term);
                    });
                }
            });
        }

        return view('features.admin-assignments.index', ['assignments' => AdminFilters::apply($query, $filters, 'selected_at')->paginate(20)->withQueryString(), 'statuses' => $statuses]);
    }

    public function show(Request $request, TaskAssignment $assignment)
    {
        $request->validate(['history_page' => ['nullable', 'integer', 'min:1', 'max:100000'], 'progress_page' => ['nullable', 'integer', 'min:1', 'max:100000']]);
        $assignment->load(['post.customer', 'provider', 'acceptedBid']);
        $history = $assignment->statusHistory()->with('actor')->paginate(20, ['*'], 'history_page')->withQueryString();
        $updates = $assignment->progressUpdates()->with('provider')->paginate(20, ['*'], 'progress_page')->withQueryString();

        return view('features.admin-assignments.show', compact('assignment', 'history', 'updates'));
    }
}
