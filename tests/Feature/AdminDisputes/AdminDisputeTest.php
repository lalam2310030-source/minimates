<?php

namespace Tests\Feature\AdminDisputes;

use App\Features\AdminDisputes\AdminDisputeService;
use App\Features\Disputes\DisputeService;
use App\Models\AdminAuditLog;
use App\Models\Dispute;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Disputes\DisputeFixtures;
use Tests\TestCase;

class AdminDisputeTest extends TestCase
{
    use DisputeFixtures, RefreshDatabase;

    public function test_admin_investigation_response_request_and_resolution_preserve_original_work(): void
    {
        $assignment = $this->ready('completed');
        $before = $assignment->fresh()->getRawOriginal();
        $case = $this->case($assignment);
        $admin = $this->admin();
        $this->actingAs($admin)->get('/admin/disputes/'.$case->id)->assertOk()->assertSee('Inspect accepted assignment')->assertSee('BDT 950.25');
        $this->post('/admin/disputes/'.$case->id.'/review', $this->decision($case, ['priority' => 'high']))->assertRedirect();
        $this->post('/admin/disputes/'.$case->id.'/note', $this->decision($case, ['reason' => 'An internal investigation note that must not be shared with members.']))->assertRedirect();
        $this->post('/admin/disputes/'.$case->id.'/request-response', $this->decision($case, ['response_party' => 'respondent']))->assertRedirect();
        $this->actingAs($case->respondent)->post('/disputes/'.$case->id.'/responses', ['expected_version' => $case->fresh()->version, 'message' => 'I have reviewed the complaint and provided my service explanation.'])->assertRedirect();
        $this->actingAs($admin)->post('/admin/disputes/'.$case->id.'/decision-pending', $this->decision($case))->assertRedirect();
        $this->post('/admin/disputes/'.$case->id.'/resolve', $this->decision($case, ['outcome' => 'manual_financial_review']))->assertRedirect();
        $this->assertSame('resolved', $case->fresh()->status);
        $this->assertSame('manual_financial_review', $case->fresh()->resolution_type);
        $this->assertSame($admin->id, $case->fresh()->assigned_admin_id);
        $this->assertNotNull($case->fresh()->resolved_at);
        $this->assertDatabaseCount('admin_audit_logs', 5);
        $this->assertDatabaseCount('dispute_status_history', 7);
        $this->assertSame($before, $assignment->fresh()->getRawOriginal());
        $this->assertSame('submitted', $assignment->acceptedBid->fresh()->status);
        foreach ([$case->complainant, $case->respondent] as $party) {
            $this->actingAs($party)->get('/disputes/'.$case->id)->assertSee('Referred for manual financial review')->assertSee('No refund')->assertDontSee('An internal investigation note');
            $this->post('/disputes/'.$case->id.'/responses', ['expected_version' => $case->fresh()->version, 'message' => 'A late response after case completion.'])->assertForbidden();
            $this->post('/disputes/'.$case->id.'/evidence', [])->assertForbidden();
        }
    }

    public function test_escalation_and_dismissal_have_valid_history_and_no_automatic_punishment(): void
    {
        $case = $this->case();
        $admin = $this->admin();
        foreach (['review', 'escalate', 'review', 'decision-pending', 'dismiss'] as $action) {
            $this->actingAs($admin)->post('/admin/disputes/'.$case->id.'/'.$action, $this->decision($case, ['outcome' => 'insufficient_evidence']))->assertRedirect();
        }
        $this->assertSame('dismissed', $case->fresh()->status);
        $this->assertSame('active', $case->respondent->fresh()->account_status);
        $this->assertSame('visible', $case->assignment->post->moderation_status);
        $this->assertDatabaseCount('admin_audit_logs', 5);
        $this->postJson('/admin/disputes/'.$case->id.'/resolve', $this->decision($case))->assertUnprocessable();
        $this->postJson('/admin/disputes/'.$case->id.'/note', $this->decision($case))->assertUnprocessable();
    }

    public function test_validation_and_invalid_transitions_are_rejected_without_false_audits(): void
    {
        $case = $this->case();
        $this->actingAs($this->admin());
        foreach ([['reason' => ''], ['reason' => ['bad']], ['reason' => str_repeat('x', 3001)], ['confirmed' => false], ['expected_version' => -1], ['priority' => 'invalid']] as $bad) {
            $this->postJson('/admin/disputes/'.$case->id.'/review', $this->decision($case, $bad))->assertUnprocessable();
        }
        foreach (['resolve', 'dismiss', 'escalate', 'request-response', 'decision-pending'] as $action) {
            $this->postJson('/admin/disputes/'.$case->id.'/'.$action, $this->decision($case))->assertUnprocessable();
        }
        $this->assertDatabaseCount('admin_audit_logs', 0);
        $this->assertSame('submitted', $case->fresh()->status);
    }

    public function test_stale_decision_cannot_ignore_new_activity_and_duplicate_final_decisions_fail(): void
    {
        $case = $this->case();
        $admin = $this->admin();
        $service = app(AdminDisputeService::class);
        $service->act($admin, $case->id, 'review', $this->decision($case));
        $stale = $this->decision($case);
        $this->actingAs($case->respondent)->post('/disputes/'.$case->id.'/responses', ['expected_version' => $case->fresh()->version, 'message' => 'Important additional information before the final decision.'])->assertRedirect();
        $this->actingAs($admin)->postJson('/admin/disputes/'.$case->id.'/decision-pending', $stale)->assertUnprocessable();
        $service->act($admin, $case->id, 'decision-pending', $this->decision($case));
        $this->actingAs($case->respondent)->post('/disputes/'.$case->id.'/responses', ['expected_version' => $case->fresh()->version, 'message' => 'New contribution during pending decision.'])->assertForbidden();
        $this->post('/disputes/'.$case->id.'/evidence', [])->assertForbidden();
        $this->actingAs($admin);
        foreach ([['outcome' => null], ['outcome' => 'refund_sent'], ['reason' => '']] as $invalidDecision) {
            $this->postJson('/admin/disputes/'.$case->id.'/resolve', $this->decision($case, $invalidDecision))->assertUnprocessable();
        }
        $decision = $this->decision($case);
        $this->post('/admin/disputes/'.$case->id.'/resolve', $decision)->assertRedirect();
        $this->postJson('/admin/disputes/'.$case->id.'/dismiss', $decision)->assertUnprocessable();
        $this->assertSame('resolved', $case->fresh()->status);
        $this->assertDatabaseCount('admin_audit_logs', 3);
    }

    public function test_platform_booking_response_requests_cannot_invent_counterparties(): void
    {
        $booking = $this->booking();
        $case = app(DisputeService::class)->create($booking->customer, $this->complaint('booking', $booking->id));
        $this->actingAs($this->admin())->post('/admin/disputes/'.$case->id.'/review', $this->decision($case))->assertRedirect();
        $this->postJson('/admin/disputes/'.$case->id.'/request-response', $this->decision($case, ['response_party' => 'respondent']))->assertUnprocessable();
        $this->post('/admin/disputes/'.$case->id.'/request-response', $this->decision($case, ['response_party' => 'complainant']))->assertRedirect();
        $this->assertSame($booking->customer_id, $case->fresh()->response_requested_from);
    }

    public function test_admin_routes_and_all_mutations_require_roles_and_csrf(): void
    {
        $case = $this->case();
        $this->get('/admin/disputes')->assertRedirect(route('admin.login'));
        foreach ([$case->complainant, $case->respondent, User::factory()->create()] as $user) {
            $this->actingAs($user)->get('/admin/disputes')->assertForbidden();
            $this->get('/admin/disputes/'.$case->id)->assertForbidden();
            foreach (array_merge(array_keys(Dispute::TRANSITIONS), ['note']) as $action) {
                $this->post('/admin/disputes/'.$case->id.'/'.$action, $this->decision($case))->assertForbidden();
            }
        }
        $this->actingAs($this->admin());
        $this->app->instance('env', 'local');
        foreach (array_merge(array_keys(Dispute::TRANSITIONS), ['note']) as $action) {
            $this->post('/admin/disputes/'.$case->id.'/'.$action, $this->decision($case))->assertStatus(419);
            $this->get('/admin/disputes/'.$case->id.'/'.$action)->assertStatus(405);
        }
    }

    public function test_audit_failure_rolls_back_decision_history_and_version_with_safe_response(): void
    {
        $case = $this->case();
        AdminAuditLog::creating(fn () => DB::statement('INSERT INTO missing_dispute_audit_table VALUES (1)'));
        try {
            $this->actingAs($this->admin())->postJson('/admin/disputes/'.$case->id.'/review', $this->decision($case))->assertUnprocessable()->assertJsonValidationErrors('operation')->assertDontSee('missing_dispute_audit_table');
        } finally {
            AdminAuditLog::flushEventListeners();
        }
        $this->assertSame('submitted', $case->fresh()->status);
        $this->assertSame(0, $case->fresh()->version);
        $this->assertDatabaseCount('dispute_status_history', 1);
        $this->assertDatabaseCount('admin_audit_logs', 0);
    }

    public function test_queue_filters_pagination_kpis_and_audit_target_use_real_cases(): void
    {
        $case = $this->case();
        $admin = $this->admin();
        $this->actingAs($admin)->get('/admin')->assertViewHas('stats', fn ($stats) => $stats['Total disputes'] === 1 && $stats['Submitted disputes'] === 1);
        $this->get('/admin/disputes?status=submitted&priority=normal&q='.urlencode($case->reference))->assertOk()->assertViewHas('disputes', fn ($page) => $page->total() === 1);
        $this->get('/admin/disputes?status=resolved')->assertViewHas('disputes', fn ($page) => $page->total() === 0);
        $this->getJson('/admin/disputes?priority=impossible')->assertUnprocessable();
        $this->post('/admin/disputes/'.$case->id.'/review', $this->decision($case))->assertRedirect();
        $this->get('/admin/audit?target_type=dispute&target_id='.$case->id)->assertViewHas('logs', fn ($logs) => $logs->total() === 1);
        for ($i = 0; $i < 20; $i++) {
            $booking = $this->booking($case->complainant);
            app(DisputeService::class)->create($case->complainant, $this->complaint('booking', $booking->id));
        }
        $this->get('/admin/disputes?page=2&sort=oldest')->assertOk()->assertViewHas('disputes', fn ($page) => $page->total() === 21 && $page->count() === 1)->assertSee('sort=oldest', false);
    }
}
