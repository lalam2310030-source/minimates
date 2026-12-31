<?php

namespace Tests\Feature\AdminReports;

use App\Features\AdminManagement\TaskModerationService;
use App\Features\AdminReports\ReportReviewService;
use App\Models\AdminAuditLog;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Tests\Feature\AdminManagement\ManagementFixtures;
use Tests\TestCase;

class ReportsTest extends TestCase
{
    use ManagementFixtures, RefreshDatabase;

    public function test_related_users_can_report_without_punishment_and_reports_remain_private(): void
    {
        $a = $this->assignment();
        $input = ['target_type' => 'user', 'target_id' => $a->provider_id, 'reason' => 'harassment', 'description' => 'Please investigate concerning conduct on this assignment.', 'reporter_id' => $a->provider_id, 'status' => 'resolved'];
        $this->actingAs($a->post->customer)->get('/reports/create?target_type=user&target_id='.$a->provider_id)->assertOk();
        $this->post('/reports', $input)->assertRedirect(route('reports.index'));
        $report = Report::firstOrFail();
        $this->assertSame($a->post->customer_id, $report->reporter_id);
        $this->assertSame('submitted', $report->status);
        $this->assertSame('active', $a->provider->fresh()->account_status);
        $this->assertSame('visible', $a->post->fresh()->moderation_status);
        $this->get('/reports')->assertSee($input['description']);
        $this->actingAs(User::factory()->create())->get('/reports')->assertDontSee($input['description']);
        $this->get('/admin/reports/'.$report->id)->assertForbidden();
        $this->actingAs($a->provider)->post('/reports', ['target_type' => 'task', 'target_id' => $a->post_id, 'reason' => 'inappropriate_content', 'description' => 'The task content contains an inappropriate request for review.'])->assertRedirect();
        $this->assertDatabaseCount('reports', 2);
        $this->assertDatabaseCount('admin_audit_logs', 0);
    }

    public function test_target_allowlist_ownership_relationships_and_required_input_are_enforced(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $a = $this->assignment();
        $this->actingAs($a->post->customer);
        $valid = ['target_type' => 'user', 'target_id' => $a->provider_id, 'reason' => 'other', 'description' => 'This is a detailed concern for an administrator.'];
        foreach ([['target_type' => 'App\\Models\\User'], ['target_id' => 0], ['reason' => 'invalid'], ['description' => ''], ['description' => str_repeat('x', 3001)], ['description' => ['array']]] as $bad) {
            $this->postJson('/reports', array_replace($valid, $bad))->assertUnprocessable();
        }
        $this->postJson('/reports', array_replace($valid, ['target_id' => 999999]))->assertNotFound();
        $this->postJson('/reports', array_replace($valid, ['target_id' => $a->post->customer_id]))->assertForbidden();
        $this->postJson('/reports', array_replace($valid, ['target_id' => $this->admin()->id]))->assertForbidden();
        $this->postJson('/reports', array_replace($valid, ['target_id' => User::factory()->create(['account_type' => 'provider'])->id]))->assertForbidden();
        $this->assertDatabaseCount('reports', 0);
    }

    public function test_open_report_duplicates_are_rejected_and_submission_is_rate_limited(): void
    {
        $a = $this->assignment();
        $this->actingAs($a->post->customer);
        $input = ['target_type' => 'user', 'target_id' => $a->provider_id, 'reason' => 'other', 'description' => 'Detailed platform concern requiring a review.'];
        $this->postJson('/reports', $input)->assertRedirect();
        for ($i = 0; $i < 4; $i++) {
            $this->postJson('/reports', $input)->assertUnprocessable();
        }
        $this->postJson('/reports', $input)->assertStatus(429);
        $this->assertDatabaseCount('reports', 1);
    }

    public function test_review_resolution_and_dismissal_are_explicit_audited_transitions(): void
    {
        $report = $this->reportRecord();
        $admin = $this->admin();
        $this->actingAs($admin)->get('/admin/reports?status=submitted&target_type=user')->assertOk()->assertSee($report->reporter->name);
        $this->postJson('/admin/reports/'.$report->id.'/resolve', $this->decision('submitted'))->assertUnprocessable();
        $this->post('/admin/reports/'.$report->id.'/review', $this->decision('submitted'))->assertRedirect();
        $this->postJson('/admin/reports/'.$report->id.'/resolve', $this->decision('under_review', ['reason' => '']))->assertUnprocessable();
        $this->post('/admin/reports/'.$report->id.'/resolve', $this->decision('under_review'))->assertRedirect();
        $this->assertSame('resolved', $report->fresh()->status);
        $this->assertSame($admin->id, $report->fresh()->reviewed_by);
        $this->postJson('/admin/reports/'.$report->id.'/dismiss', $this->decision('under_review'))->assertUnprocessable();
        $this->get('/admin/reports/'.$report->id)->assertSee('report under review')->assertSee('report resolved');
        $other = $this->reportRecord();
        $this->post('/admin/reports/'.$other->id.'/dismiss', $this->decision('submitted'))->assertRedirect();
        $this->assertSame('dismissed', $other->fresh()->status);
        $this->assertDatabaseCount('admin_audit_logs', 3);
        $this->assertSame('active', $report->targetUser->fresh()->account_status);
    }

    public function test_audit_filters_are_private_escaped_and_match_actual_decisions(): void
    {
        $report = $this->reportRecord();
        $admin = $this->admin();
        $this->actingAs($admin)->post('/admin/reports/'.$report->id.'/dismiss', $this->decision('submitted', ['reason' => '<script>recorded decision</script>']))->assertRedirect();
        $this->get('/admin/audit?admin_id='.$admin->id.'&action=report_dismissed&target_type=report&target_id='.$report->id.'&from='.today()->toDateString().'&to='.today()->toDateString())->assertOk()->assertViewHas('logs', fn ($logs) => $logs->total() === 1)->assertSee('&lt;script&gt;', false)->assertDontSee('<script>recorded', false);
        $this->get('/admin/audit?action=customer_suspended')->assertViewHas('logs', fn ($logs) => $logs->total() === 0);
        $this->getJson('/admin/audit?target_type=App%5CModels%5CUser')->assertUnprocessable();
        $this->actingAs($report->reporter)->post('/admin/reports/'.$report->id.'/review', $this->decision('submitted'))->assertForbidden();
        $this->get('/admin/audit')->assertForbidden();
    }

    public function test_audit_failure_rolls_back_report_and_task_decisions(): void
    {
        $report = $this->reportRecord();
        $a = $this->assignment();
        $admin = $this->admin();
        AdminAuditLog::creating(fn () => throw new \RuntimeException('Audit unavailable'));
        try {
            foreach ([fn () => app(ReportReviewService::class)->change($admin, $report->id, 'review', $this->decision('submitted')),
                fn () => app(TaskModerationService::class)->change($admin, $a->post_id, true, $this->decision('visible'))] as $operation) {
                try {
                    $operation();
                    $this->fail('Expected audit failure');
                } catch (\RuntimeException $e) {
                    $this->assertSame('Audit unavailable', $e->getMessage());
                }
            }
        } finally {
            AdminAuditLog::flushEventListeners();
        }
        $this->assertSame('submitted', $report->fresh()->status);
        $this->assertSame('visible', $a->post->fresh()->moderation_status);
        $this->assertDatabaseCount('admin_audit_logs', 0);
    }
}
