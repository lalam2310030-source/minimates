<?php

namespace Tests\Feature\TaskProgress;

use App\Features\TaskProgress\TaskProgressService;
use App\Models\TaskStatusHistory;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TaskProgressTest extends TestCase
{
    use ProgressFixtures, RefreshDatabase;

    public function test_acknowledged_provider_starts_once_without_changing_winner_or_price(): void
    {
        $a = $this->ready();
        $identity = $a->only('post_id', 'accepted_bid_id', 'provider_id', 'acknowledged_at');
        $this->actingAs($a->provider);
        $this->action($a, 'provider.task-progress.start', ['provider_id' => 999, 'amount' => 1])->assertSessionHasNoErrors();
        $this->assertSame('in_progress', $a->fresh()->status);
        $started = $a->fresh()->started_at;
        $this->assertNotNull($started);
        $this->travel(1)->hours();
        $this->action($a, 'provider.task-progress.start')->assertSessionHasErrors('assignment');
        $this->assertEquals($started, $a->fresh()->started_at);
        $this->assertSame(1, $a->statusHistory()->where('action', 'work_started')->count());
        $this->assertEquals($identity, $a->fresh()->only(array_keys($identity)));
        $this->assertSame('950.25', $a->acceptedBid->amount);
        $this->assertDatabaseCount('task_assignments', 1);
        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_persistent_progress_has_real_author_one_ordered_timeline_and_escaped_content(): void
    {
        $a = $this->ready('in_progress');
        $this->actingAs($a->provider);
        foreach (['Inspected the kitchen pipes.', '<script>alert("xss")</script> New tap installed.'] as $message) {
            $this->action($a, 'provider.task-progress.update', ['note' => $message])->assertSessionHasNoErrors();
        }
        $this->assertDatabaseCount('task_progress_updates', 2);
        $this->assertSame([$a->provider_id, $a->provider_id], $a->progressUpdates()->pluck('provider_id')->all());
        $this->assertDatabaseHas('task_status_history', ['actor_id' => $a->provider_id, 'action' => 'progress_submitted', 'old_status' => 'in_progress', 'new_status' => 'in_progress', 'note' => null]);
        $this->actingAs($a->post->customer)->get(route('customer.task-progress.show', $a->id))->assertOk()
            ->assertSeeInOrder(['Inspected the kitchen pipes.', 'New tap installed.'])->assertSee('&lt;script&gt;', false)->assertDontSee('<script>alert', false);
    }

    #[DataProvider('badNotes')]
    public function test_invalid_notes_are_rejected_for_all_note_actions(mixed $note): void
    {
        $a = $this->ready('in_progress');
        $this->actingAs($a->provider);
        foreach (['provider.task-progress.update', 'provider.task-progress.completion'] as $route) {
            $this->action($a, $route, ['note' => $note])->assertSessionHasErrors('note');
        }
        $this->assertDatabaseCount('task_progress_updates', 0);
        $this->action($a, 'provider.task-progress.completion', ['note' => 'Repair is complete and tested.'])->assertSessionHasNoErrors();
        $this->actingAs($a->post->customer);
        $this->action($a, 'customer.task-progress.revision', ['note' => $note])->assertSessionHasErrors('note');
    }

    public static function badNotes(): array
    {
        return [[''], ['  \t '], [str_repeat("\u{00a0}", 20)], ['short'], [str_repeat('x', 5001)], [['not a string']], [null]];
    }

    #[DataProvider('ineligibleStates')]
    public function test_invalid_states_cannot_start_or_write_progress(string $state): void
    {
        $a = $this->ready('selected');
        $a->forceFill(['status' => $state])->save();
        $this->actingAs($a->provider);
        foreach (['provider.task-progress.start', 'provider.task-progress.update', 'provider.task-progress.completion'] as $route) {
            $this->action($a, $route, str_ends_with($route, 'start') ? [] : ['note' => 'The repair has been tested.'])->assertSessionHasErrors('assignment');
        }
        $this->assertDatabaseCount('task_status_history', 0);
    }

    public static function ineligibleStates(): array
    {
        return [['selected'], ['cancelled'], ['disputed'], ['completed'], ['in_progress'], ['completion_submitted']];
    }

    public function test_ineligible_selection_and_stale_version_are_rechecked(): void
    {
        $a = $this->ready('in_progress');
        $this->actingAs($a->provider);
        $this->action($a, 'provider.task-progress.update', ['version' => 0, 'note' => 'A stale progress message.'])->assertSessionHasErrors('assignment');
        foreach (['post', 'acceptedBid', 'provider'] as $relation) {
            $record = $a->$relation;
            $field = $relation === 'provider' ? 'account_type' : 'status';
            $original = $record->$field;
            $record->$field = $relation === 'provider' ? 'customer' : ($relation === 'post' ? 'cancelled' : 'withdrawn');
            $record->save();
            $response = $this->action($a, 'provider.task-progress.update', ['note' => 'An ineligible progress message.']);
            if ($relation === 'provider') {
                $response->assertForbidden();
            } else {
                $response->assertSessionHasErrors('assignment');
            }
            $record->$field = $original;
            $record->save();
        }
        $this->assertDatabaseCount('task_progress_updates', 0);
    }

    public function test_history_insert_failure_rolls_back_assignment_and_progress(): void
    {
        $a = $this->ready('in_progress');
        DB::statement("CREATE TRIGGER reject_progress_history BEFORE INSERT ON task_status_history BEGIN SELECT RAISE(ABORT, 'test failure'); END");
        try {
            app(TaskProgressService::class)->perform($a->provider, $a->id, 'addProgress', 1, 'The new tap has been installed.');
            $this->fail('Expected history failure');
        } catch (QueryException) {
            $this->assertDatabaseCount('task_progress_updates', 0);
            $this->assertSame(1, $a->fresh()->progress_version);
            $this->assertSame('in_progress', $a->fresh()->status);
        }
        DB::statement('DROP TRIGGER reject_progress_history');
        TaskStatusHistory::creating(function () {
            throw new \RuntimeException('History unavailable');
        });
        try {
            app(TaskProgressService::class)->perform($a->provider, $a->id, 'submitCompletion', 1, 'The new tap has been installed.');
            $this->fail('Expected history failure');
        } catch (\RuntimeException) {
            $this->assertNull($a->fresh()->completion_submitted_at);
            $this->assertSame('in_progress', $a->fresh()->status);
        } finally {
            TaskStatusHistory::flushEventListeners();
        }
    }

    public function test_additive_migration_preserves_selection_and_refuses_lossy_rollback(): void
    {
        $a = $this->ready('selected');
        $before = $a->fresh()->getAttributes();
        $migration = require database_path('migrations/2026_12_02_000000_add_task_progress_tracking.php');
        $migration->down();
        $migration->up();
        $this->assertEquals($before, $a->fresh()->getAttributes());
        $this->ready('in_progress');
        $this->expectException(\RuntimeException::class);
        $migration->down();
    }

    public function test_both_dashboards_filters_and_progress_empty_states_use_real_assignment_data(): void
    {
        $a = $this->ready('completed');
        $other = $this->ready('completed');
        $this->actingAs($a->provider)->get(route('provider.dashboard'))->assertOk()->assertSee('Task Progress')->assertSee('Completed')->assertViewHas('stats', fn ($stats) => $stats['Completed Tasks'] === 1);
        $this->get(route('provider.assignments.index', ['status' => 'completed']))->assertOk()->assertViewHas('assignments', fn ($rows) => $rows->count() === 1);
        $this->get(route('provider.task-progress.show', $a->id))->assertOk()->assertSee('No progress updates yet.')
            ->assertSee('task-progress.css')->assertSee('task-progress.js')
            ->assertSee('assets/css/features/dashboard-theme/dashboard-theme.css', false)
            ->assertSee('dashboard-workspace', false)->assertDontSee('name="note"', false);
        $this->actingAs($a->post->customer)->get(route('dashboard'))->assertOk()->assertSee('Task Progress')->assertDontSee($other->provider->name);
        $this->get(route('customer.task-progress.show', $a->id))->assertOk()->assertSee('Task completed successfully.')
            ->assertSee('assets/css/features/dashboard-theme/dashboard-theme.css', false)
            ->assertSee('dashboard-workspace', false);
    }
}
