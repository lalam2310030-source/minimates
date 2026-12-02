<?php

namespace App\Features\TaskProgress;

use App\Models\TaskAssignment;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

class CustomerCompletionController
{
    public function show(int $assignment, TaskProgressController $progress): View
    {
        $assignment = TaskAssignment::with('post.customer', 'provider', 'acceptedBid')->findOrFail($assignment);
        Gate::authorize('reviewCompletion', $assignment);

        return $progress->details($assignment, false);
    }

    public function confirm(ProgressActionRequest $request, int $assignment, TaskProgressService $service): RedirectResponse
    {
        $service->perform($request->user(), $assignment, 'confirmCompletion', (int) $request->validated('version'));

        return redirect()->route('customer.task-progress.show', $assignment)->with('status', 'Task completed successfully.');
    }

    public function requestRevision(ProgressActionRequest $request, int $assignment, TaskProgressService $service): RedirectResponse
    {
        $service->perform($request->user(), $assignment, 'requestRevision', (int) $request->validated('version'), $request->validated('note'));

        return redirect()->route('customer.task-progress.show', $assignment)->with('status', 'Correction requested. Your provider can continue work.');
    }
}
