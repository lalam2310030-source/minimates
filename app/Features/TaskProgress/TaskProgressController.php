<?php

namespace App\Features\TaskProgress;

use App\Models\TaskAssignment;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

class TaskProgressController
{
    public function show(int $assignment): View
    {
        $assignment = TaskAssignment::with('post.customer', 'provider', 'acceptedBid')->findOrFail($assignment);
        Gate::authorize('viewAsProvider', $assignment);

        return $this->details($assignment, true);
    }

    public function details(TaskAssignment $assignment, bool $isProvider): View
    {
        $assignment->load('statusHistory.actor:id,name', 'statusHistory.progressUpdate');

        return view('features.task-progress.show', compact('assignment', 'isProvider') + [
            'feature' => 'task-progress', 'activePage' => $isProvider ? 'assignments' : 'bidding-posts', 'pageLabel' => 'Task progress',
        ]);
    }

    public function start(ProgressActionRequest $request, int $assignment, TaskProgressService $service): RedirectResponse
    {
        return $this->perform($request, $assignment, $service, 'start', 'Work started. You can now post progress updates.');
    }

    public function storeUpdate(ProgressActionRequest $request, int $assignment, TaskProgressService $service): RedirectResponse
    {
        return $this->perform($request, $assignment, $service, 'addProgress', 'Progress update saved.');
    }

    public function submitCompletion(ProgressActionRequest $request, int $assignment, TaskProgressService $service): RedirectResponse
    {
        return $this->perform($request, $assignment, $service, 'submitCompletion', 'Completion submitted. Awaiting customer confirmation.');
    }

    private function perform(ProgressActionRequest $request, int $assignment, TaskProgressService $service, string $action, string $message): RedirectResponse
    {
        $service->perform($request->user(), $assignment, $action, (int) $request->validated('version'), $request->validated('note'));

        return redirect()->route('provider.task-progress.show', $assignment)->with('status', $message);
    }
}
