<?php

namespace Tests\Feature\TaskAssignment;

use App\Features\TaskAssignment\TaskAssignmentService;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TaskAssignmentTest extends TestCase
{
    use AssignmentFixtures, RefreshDatabase;

    public function test_f4_record_is_reused_and_both_parties_can_view_full_assignment(): void
    {
        $assignment = $this->assignment();
        $this->assertSame($assignment->id, $assignment->post->selection->id);
        $this->assertSame($assignment->id, $assignment->acceptedBid->selectedAssignment->id);
        $this->assertSame($assignment->provider_id, $assignment->acceptedBid->provider_id);
        $this->actingAs($assignment->provider)->get(route('provider.assignments.index'))->assertOk()->assertSee($assignment->post->title)->assertSee('950.25');
        $this->get(route('provider.assignments.show', $assignment->id))->assertOk()
            ->assertSee($assignment->post->description)->assertSee($assignment->acceptedBid->message)
            ->assertSee($assignment->post->customer->name)->assertSee('Acknowledge Assignment')
            ->assertDontSee($assignment->post->customer->email)->assertDontSee($assignment->post->customer->phone)
            ->assertDontSee('Start Work')->assertDontSee('Mark Completed');
        $this->actingAs($assignment->post->customer)->get(route('customer.assignments.show', $assignment->id))->assertOk()
            ->assertSee($assignment->provider->name)->assertSee('950.25')->assertSee('Awaiting Provider Acknowledgement')->assertDontSee($assignment->provider->email);
        $this->assertDatabaseCount('task_assignments', 1);
    }

    public function test_acknowledgement_persists_and_repeats_preserve_original_receipt_and_selection(): void
    {
        $assignment = $this->assignment();
        $selected = $assignment->selected_at->toDateTimeString();
        $this->freezeTime();
        $this->actingAs($assignment->provider)->post(route('provider.assignments.acknowledge', $assignment->id), [
            'confirmed' => 1, 'provider_id' => 99999, 'post_id' => 99999, 'status' => 'completed', 'acknowledged_at' => '2000-01-01',
        ])->assertRedirect(route('provider.assignments.show', $assignment->id))->assertSessionHasNoErrors();
        $first = $assignment->fresh()->acknowledged_at;
        $this->assertTrue($first->equalTo(now()->startOfSecond()));
        $this->travel(2)->hours();
        $this->post(route('provider.assignments.acknowledge', $assignment->id), ['confirmed' => 1])->assertSessionHasNoErrors();
        $fresh = $assignment->fresh();
        $this->assertTrue($first->equalTo($fresh->acknowledged_at));
        $this->assertSame('acknowledged', $fresh->status);
        $this->assertSame($assignment->provider_id, $fresh->provider_id);
        $this->assertSame($selected, $fresh->selected_at->toDateTimeString());
        $this->assertSame('closed', $fresh->post->status);
        $this->assertSame('submitted', $fresh->acceptedBid->status);
        $this->assertDatabaseCount('task_assignments', 1);
        $this->get(route('provider.assignments.show', $assignment->id))->assertOk()->assertSee('Provider Acknowledged')->assertDontSee('Acknowledge Assignment</button>', false);
        $this->actingAs($assignment->post->customer)->get(route('customer.assignments.show', $assignment->id))->assertOk()->assertSee('Your selected provider has acknowledged the assignment.');
        $this->get(route('bidding-posts.show', $assignment->post_id))->assertOk()->assertSee('Your selected provider has acknowledged the assignment.')->assertSee('950.25');
        $this->get(route('customer.bids.selection', $assignment->post_id))->assertOk()->assertSee('Provider Acknowledged');
        $this->get(route('dashboard'))->assertOk()->assertSee('Provider Acknowledged');
    }

    #[DataProvider('ineligibleStates')]
    public function test_invalid_or_cancelled_selection_rejects_acknowledgement(string $change): void
    {
        $assignment = $this->assignment();
        match ($change) {
            'cancelled', 'completed', 'in_progress' => $assignment->update(['status' => $change]),
            'post_cancelled' => $assignment->post->forceFill(['status' => 'cancelled'])->save(),
            'bid_withdrawn' => $assignment->acceptedBid->update(['status' => 'withdrawn']),
            'provider_role' => $assignment->provider->update(['account_type' => 'customer']),
            'customer_role' => $assignment->post->customer->update(['account_type' => 'provider']),
            'inconsistent_timestamp' => $assignment->update(['acknowledged_at' => now()]),
            'missing_timestamp' => $assignment->update(['status' => 'acknowledged']),
        };
        $response = $this->actingAs($assignment->provider->fresh())->post(route('provider.assignments.acknowledge', $assignment->id), ['confirmed' => 1]);
        if ($change === 'provider_role') {
            $response->assertForbidden();
        } else {
            $response->assertSessionHasErrors('assignment');
        }
        $this->assertDatabaseCount('task_assignments', 1);
        if ($change !== 'inconsistent_timestamp') {
            $this->assertNull($assignment->fresh()->acknowledged_at);
        }
    }

    public static function ineligibleStates(): array
    {
        return array_map(fn ($state) => [$state], ['cancelled', 'completed', 'in_progress', 'post_cancelled', 'bid_withdrawn', 'provider_role', 'customer_role', 'inconsistent_timestamp', 'missing_timestamp']);
    }

    public function test_history_remains_visible_after_preferred_date_and_acknowledgement_is_allowed(): void
    {
        $assignment = $this->assignment();
        $assignment->post->forceFill(['preferred_date' => today()->subDays(4)])->save();
        $this->actingAs($assignment->provider)->get(route('provider.assignments.show', $assignment->id))->assertOk();
        $this->post(route('provider.assignments.acknowledge', $assignment->id), ['confirmed' => 1])->assertSessionHasNoErrors();
    }

    public function test_search_filters_pagination_and_statistics_are_scoped_to_provider(): void
    {
        $provider = User::factory()->create(['account_type' => 'provider']);
        for ($i = 0; $i < 11; $i++) {
            $assignment = $this->assignment($provider, 'Kitchen repair '.$i);
        }
        $assignment->post->forceFill(['category' => 'cleaning'])->save();
        app(TaskAssignmentService::class)->acknowledge($provider, $assignment->id);
        $foreign = $this->assignment(null, 'Private foreign task');
        $this->actingAs($provider)->get(route('provider.assignments.index', ['search' => 'Kitchen', 'status' => 'selected']))->assertOk()
            ->assertDontSee($foreign->post->title)->assertDontSee('Kitchen repair 10')
            ->assertViewHas('assignments', fn ($rows) => $rows->total() === 10)
            ->assertViewHas('stats', fn ($stats) => $stats['Total Assignments'] === 11 && $stats['Acknowledged Assignments'] === 1 && $stats['Awaiting Acknowledgement'] === 10);
        $this->get(route('provider.assignments.index', ['search' => 'Kitchen']))->assertOk()->assertSee('search=Kitchen', false)->assertViewHas('assignments', fn ($rows) => $rows->count() === 10 && $rows->total() === 11 && $rows->first()->id === $assignment->id);
        $this->get(route('provider.assignments.index', ['category' => 'cleaning', 'status' => 'acknowledged']))->assertViewHas('assignments', fn ($rows) => $rows->total() === 1);
        $this->get(route('provider.dashboard'))->assertOk()->assertSee('Recent Assignments')
            ->assertViewHas('stats', fn ($stats) => $stats['Total Assignments'] === 11 && $stats['Acknowledged Assignments'] === 1 && $stats['Total bids'] === 11 && $stats['Available tasks'] === 0);
        foreach (['status' => 'completed', 'search' => ['array'], 'category' => 'invalid', 'page' => 0] as $key => $value) {
            $this->get(route('provider.assignments.index', [$key => $value]))->assertSessionHasErrors($key);
        }
    }

    public function test_empty_lists_unselected_tasks_and_escaped_content_render(): void
    {
        $provider = User::factory()->create(['account_type' => 'provider']);
        $this->actingAs($provider)->get(route('provider.assignments.index'))->assertOk()->assertSee('No assignments found.');
        $this->get(route('provider.dashboard'))->assertOk()->assertSee('No assignments yet.');
        $assignment = $this->assignment($provider);
        $assignment->post->forceFill(['title' => '<script>alert(1)</script>'])->save();
        $assignment->acceptedBid->update(['message' => '<script>alert(2)</script>']);
        $this->get(route('provider.assignments.show', $assignment->id))->assertSee('&lt;script&gt;', false)->assertDontSee('<script>alert', false);
        $task = $assignment->post->replicate();
        $task->status = 'open';
        $task->save();
        $this->actingAs($assignment->post->customer)->get(route('bidding-posts.show', $task->id))->assertOk()->assertSee('No provider assignment yet.');
    }

    public function test_database_failure_rolls_back_acknowledgement(): void
    {
        $assignment = $this->assignment();
        DB::statement("CREATE TRIGGER reject_ack BEFORE UPDATE ON task_assignments BEGIN SELECT RAISE(ABORT, 'test failure'); END");
        try {
            app(TaskAssignmentService::class)->acknowledge($assignment->provider, $assignment->id);
            $this->fail('Expected database failure');
        } catch (QueryException) {
            $this->assertSame('selected', $assignment->fresh()->status);
            $this->assertNull($assignment->fresh()->acknowledged_at);
        }
    }

    public function test_migration_rollback_refuses_to_discard_acknowledgements(): void
    {
        $assignment = $this->assignment();
        app(TaskAssignmentService::class)->acknowledge($assignment->provider, $assignment->id);
        $migration = require database_path('migrations/2026_12_01_000001_extend_task_assignments_for_acknowledgement.php');
        $this->expectException(\RuntimeException::class);
        $migration->down();
    }

    public function test_additive_migration_preserves_existing_f4_selection(): void
    {
        $assignment = $this->assignment();
        $before = $assignment->only('id', 'post_id', 'accepted_bid_id', 'provider_id', 'status', 'selected_at');
        $migration = require database_path('migrations/2026_12_01_000001_extend_task_assignments_for_acknowledgement.php');
        $migration->down();
        $migration->up();
        $this->assertEquals($before, $assignment->fresh()->only(array_keys($before)));
        $this->assertNull($assignment->fresh()->acknowledged_at);
    }
}
