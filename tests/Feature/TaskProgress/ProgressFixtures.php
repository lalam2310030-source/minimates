<?php

namespace Tests\Feature\TaskProgress;

use App\Features\TaskAssignment\TaskAssignmentService;
use App\Features\TaskProgress\TaskProgressService;
use App\Models\TaskAssignment;
use Tests\Feature\TaskAssignment\AssignmentFixtures;

trait ProgressFixtures
{
    use AssignmentFixtures;

    private function ready(string $state = 'acknowledged', string $amount = '950.25'): TaskAssignment
    {
        $assignment = $this->assignment(null, 'Repair kitchen plumbing', $amount);
        if ($state === 'selected') {
            return $assignment;
        }
        $assignment = app(TaskAssignmentService::class)->acknowledge($assignment->provider, $assignment->id);
        if ($state !== 'acknowledged') {
            $assignment = app(TaskProgressService::class)->perform($assignment->provider, $assignment->id, 'start', 0);
        }
        if (in_array($state, ['completion_submitted', 'completed'], true)) {
            $assignment = app(TaskProgressService::class)->perform($assignment->provider, $assignment->id, 'submitCompletion', 1, 'The plumbing repair is finished and tested.');
        }
        if ($state === 'completed') {
            $assignment = app(TaskProgressService::class)->perform($assignment->post->customer, $assignment->id, 'confirmCompletion', 2);
        }

        return $assignment->fresh();
    }

    private function action(TaskAssignment $assignment, string $route, array $data = [])
    {
        return $this->post(route($route, $assignment->id), array_replace(['version' => $assignment->fresh()->progress_version], $data));
    }
}
