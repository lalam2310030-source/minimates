<?php

namespace App\Features\TaskAssignment;

use App\Models\TaskAssignment;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;

class CustomerAssignmentController
{
    public function show(int $assignment): View
    {
        $assignment = TaskAssignment::with('post', 'provider:id,name', 'acceptedBid')->findOrFail($assignment);
        Gate::authorize('viewAsCustomer', $assignment);

        return view('features.task-assignment.customer-show', compact('assignment') + [
            'feature' => 'task-assignment', 'activePage' => 'bidding-posts', 'pageLabel' => 'Assignment details',
        ]);
    }
}
