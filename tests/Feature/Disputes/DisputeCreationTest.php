<?php

namespace Tests\Feature\Disputes;

use App\Models\Dispute;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DisputeCreationTest extends TestCase
{
    use DisputeFixtures, RefreshDatabase;

    public static function partiesAndStates(): array
    {
        $data = [];
        foreach (['customer', 'provider'] as $role) {
            foreach (['selected', 'acknowledged', 'in_progress', 'completion_submitted', 'completed'] as $state) {
                $data[] = [$role, $state];
            }
        }

        return $data;
    }

    #[DataProvider('partiesAndStates')]
    public function test_real_assignment_participants_can_open_cases_without_changing_service_history(string $role, string $state): void
    {
        $assignment = $this->ready($state);
        $before = $assignment->fresh()->getRawOriginal();
        $user = $role === 'customer' ? $assignment->post->customer : $assignment->provider;
        $this->actingAs($user)->get('/disputes/create?service_type=assignment&service_id='.$assignment->id)->assertOk()->assertSee($assignment->post->title);
        $this->post('/disputes', $this->complaint('assignment', $assignment->id, ['respondent_id' => $user->id, 'complainant_id' => 9999, 'status' => 'resolved', 'priority' => 'urgent', 'assigned_admin_id' => 9999]))->assertRedirect();
        $case = Dispute::sole();
        $this->assertSame($user->id, $case->complainant_id);
        $this->assertSame($role === 'customer' ? $assignment->provider_id : $assignment->post->customer_id, $case->respondent_id);
        $this->assertSame('submitted', $case->status);
        $this->assertSame('normal', $case->priority);
        $this->assertNull($case->assigned_admin_id);
        $this->assertSame($before, $assignment->fresh()->getRawOriginal());
        $this->assertDatabaseCount('dispute_status_history', 1);
        $this->assertDatabaseCount('admin_audit_logs', 0);
        $this->assertDatabaseCount('reports', 0);
    }

    public function test_booking_complaints_have_no_invented_respondent_and_preserve_original_record(): void
    {
        $booking = $this->booking();
        $before = $booking->fresh()->getRawOriginal();
        $this->actingAs($booking->customer)->post('/disputes', $this->complaint('booking', $booking->id))->assertRedirect();
        $case = Dispute::sole();
        $this->assertNull($case->respondent_id);
        $this->assertNull($case->task_assignment_id);
        $this->get('/disputes/'.$case->id)->assertOk()->assertSee('Platform complaint')->assertDontSee('name="respondent_id"', false);
        $this->assertSame($before, $booking->fresh()->getRawOriginal());
    }

    public function test_unrelated_accounts_invalid_contexts_and_old_records_are_rejected(): void
    {
        $a = $this->ready();
        $booking = $this->booking();
        $this->actingAs(User::factory()->create())->post('/disputes', $this->complaint('assignment', $a->id))->assertForbidden();
        $this->post('/disputes', $this->complaint('booking', $booking->id))->assertNotFound();
        $this->actingAs($a->provider)->postJson('/disputes', $this->complaint('unknown', $a->id))->assertUnprocessable();
        $this->post('/disputes', $this->complaint('assignment', 999999))->assertNotFound();
        $this->post('/disputes', $this->complaint('booking', $booking->id))->assertNotFound();
        $a->forceFill(['selected_at' => now()->subDays(181)])->save();
        $this->postJson('/disputes', $this->complaint('assignment', $a->id))->assertUnprocessable();
        $booking->forceFill(['created_at' => now()->subDays(181)])->save();
        $this->actingAs($booking->customer)->postJson('/disputes', $this->complaint('booking', $booking->id))->assertUnprocessable();
        $this->assertDatabaseCount('disputes', 0);
    }

    public function test_validation_and_duplicate_prevention_apply_to_both_case_parties(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $a = $this->ready();
        $this->actingAs($a->provider);
        foreach ([['subject' => ''], ['subject' => ['array']], ['description' => ''], ['description' => str_repeat('x', 5001)], ['category' => 'fake']] as $bad) {
            $this->postJson('/disputes', $this->complaint('assignment', $a->id, $bad))->assertUnprocessable();
        }
        $case = $this->case($a);
        $this->postJson('/disputes', $this->complaint('assignment', $a->id))->assertUnprocessable();
        $this->assertDatabaseCount('disputes', 1);
        $this->expectException(QueryException::class);
        $copy = $case->getRawOriginal();
        unset($copy['id'], $copy['open_booking_id'], $copy['open_assignment_id']);
        $copy['reference'] = 'DIFFERENT-REFERENCE';
        DB::table('disputes')->insert($copy);
    }

    public function test_submission_rate_limit_is_enforced(): void
    {
        $a = $this->ready();
        $this->actingAs($a->provider);
        $this->post('/disputes', $this->complaint('assignment', $a->id))->assertRedirect();
        for ($i = 0; $i < 4; $i++) {
            $this->postJson('/disputes', $this->complaint('assignment', $a->id))->assertUnprocessable();
        }
        $this->postJson('/disputes', $this->complaint('assignment', $a->id))->assertStatus(429);
    }
}
