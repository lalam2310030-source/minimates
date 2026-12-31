<?php

namespace Tests\Feature\TaskProgress;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TaskCompletionTest extends TestCase
{
    use ProgressFixtures, RefreshDatabase;

    public function test_submission_awaits_customer_and_replays_do_not_duplicate_events(): void
    {
        $a = $this->ready('in_progress');
        $this->actingAs($a->provider);
        $this->action($a, 'provider.task-progress.completion', ['note' => 'All pipes repaired and pressure tested.'])->assertSessionHasNoErrors()->assertSessionHas('status', 'Completion submitted. Awaiting customer confirmation.');
        $this->assertSame('completion_submitted', $a->fresh()->status);
        $this->assertNotNull($a->fresh()->completion_submitted_at);
        $this->assertNull($a->fresh()->completed_at);
        $this->action($a, 'provider.task-progress.completion', ['note' => 'Repeated completion submission.'])->assertSessionHasErrors('assignment');
        $this->assertSame(1, $a->statusHistory()->where('action', 'completion_submitted')->count());
        $this->actingAs($a->post->customer)->get(route('customer.task-progress.show', $a->id))->assertOk()->assertSee('Confirm Completion')->assertSee('Request Correction')->assertSee('All pipes repaired and pressure tested.')->assertSee('950.25');
    }

    public function test_owner_confirms_once_and_every_regular_mutation_is_blocked_after_completion(): void
    {
        $a = $this->ready('completion_submitted');
        $this->actingAs($a->post->customer);
        $this->action($a, 'customer.task-progress.confirm')->assertSessionHasNoErrors()->assertSessionHas('status', 'Task completed successfully.');
        $completed = $a->fresh()->completed_at;
        $this->assertNotNull($completed);
        $this->assertSame('completed', $a->fresh()->status);
        foreach (['confirm', 'revision'] as $action) {
            $this->action($a, 'customer.task-progress.'.$action, $action === 'revision' ? ['note' => 'This cannot reopen completed work.'] : [])->assertSessionHasErrors('assignment');
        }
        $this->actingAs($a->provider);
        foreach (['start', 'update', 'completion'] as $action) {
            $this->action($a, 'provider.task-progress.'.$action, $action === 'start' ? [] : ['note' => 'This must not change completed work.'])->assertSessionHasErrors('assignment');
        }
        $this->assertEquals($completed, $a->fresh()->completed_at);
        $this->assertSame(1, $a->statusHistory()->where('action', 'completion_confirmed')->count());
    }

    public function test_correction_preserves_first_start_history_winner_and_supports_resubmission(): void
    {
        $a = $this->ready('completion_submitted');
        $started = $a->started_at;
        $submission = $a->completion_submitted_at;
        $this->actingAs($a->post->customer);
        $this->action($a, 'customer.task-progress.revision', ['note' => 'Please seal the remaining pipe joint.'])->assertSessionHasNoErrors();
        $this->assertSame('in_progress', $a->fresh()->status);
        $this->assertNull($a->fresh()->completion_submitted_at);
        $this->assertEquals($submission, $a->statusHistory()->where('action', 'completion_submitted')->sole()->created_at);
        $this->assertDatabaseHas('task_status_history', ['actor_id' => $a->post->customer_id, 'action' => 'correction_requested', 'note' => 'Please seal the remaining pipe joint.']);
        $this->actingAs($a->provider)->get(route('provider.task-progress.show', $a->id))->assertSee('Please seal the remaining pipe joint.');
        $this->action($a, 'provider.task-progress.update', ['note' => 'Sealed and retested the remaining joint.'])->assertSessionHasNoErrors();
        $this->travel(2)->hours();
        $this->action($a, 'provider.task-progress.completion', ['note' => 'All joints are sealed and retested.'])->assertSessionHasNoErrors();
        $this->assertEquals($started, $a->fresh()->started_at);
        $this->assertTrue($a->fresh()->completion_submitted_at->gt($submission));
        $this->assertSame(2, $a->statusHistory()->where('action', 'completion_submitted')->count());
        $this->actingAs($a->post->customer);
        $this->action($a, 'customer.task-progress.confirm', ['version' => 2])->assertSessionHasErrors('assignment');
        $this->assertSame('completion_submitted', $a->fresh()->status);
        $this->action($a, 'customer.task-progress.confirm')->assertSessionHasNoErrors();
        $this->assertDatabaseCount('task_assignments', 1);
        $this->assertSame('950.25', $a->acceptedBid->fresh()->amount);
    }

    public function test_no_state_can_skip_provider_submission_or_work_start(): void
    {
        foreach (['selected', 'acknowledged', 'in_progress'] as $state) {
            $a = $this->ready($state);
            $this->actingAs($a->post->customer);
            $this->action($a, 'customer.task-progress.confirm')->assertSessionHasErrors('assignment');
            $this->action($a, 'customer.task-progress.revision', ['note' => 'Cannot correct before submission.'])->assertSessionHasErrors('assignment');
            if ($state !== 'in_progress') {
                $this->actingAs($a->provider);
                $this->action($a, 'provider.task-progress.completion', ['note' => 'Cannot submit before starting work.'])->assertSessionHasErrors('assignment');
            }
            $this->assertSame($state, $a->fresh()->status);
        }
    }
}
