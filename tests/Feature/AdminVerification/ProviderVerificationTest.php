<?php

namespace Tests\Feature\AdminVerification;

use App\Models\AdminAuditLog;
use App\Models\ProviderVerificationRequest;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\AdminManagement\ManagementFixtures;
use Tests\TestCase;

class ProviderVerificationTest extends TestCase
{
    use ManagementFixtures, RefreshDatabase;

    public function test_provider_submits_private_evidence_and_only_owner_and_admin_can_download(): void
    {
        Storage::fake('verification');
        $provider = User::factory()->create(['account_type' => 'provider']);
        $this->actingAs($provider)->post('/provider/verification', ['professional_details' => str_repeat('Professional plumbing service experience. ', 3), 'evidence' => UploadedFile::fake()->create('training.pdf', 10, 'application/pdf'), 'status' => 'approved', 'reviewed_by' => 1])->assertRedirect();
        $request = ProviderVerificationRequest::firstOrFail();
        $this->assertSame('pending', $request->status);
        $this->assertNull($request->reviewed_by);
        Storage::disk('verification')->assertExists($request->evidence_path);
        $this->get('/verification/'.$request->id.'/evidence')->assertOk()->assertDownload();
        foreach (['customer', 'provider'] as $role) {
            $this->actingAs(User::factory()->create(['account_type' => $role]))->get('/verification/'.$request->id.'/evidence')->assertForbidden();
        }
        $this->actingAs($this->admin())->get('/verification/'.$request->id.'/evidence')->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get('/admin/verification/'.$request->id)->assertOk()->assertSee('Download private professional evidence');
    }

    public function test_duplicate_pending_requests_are_blocked_in_application_and_database(): void
    {
        $request = $this->pending();
        $this->actingAs($request->provider)->postJson('/provider/verification', ['professional_details' => str_repeat('Experienced plumber. ', 4)])->assertUnprocessable();
        $this->assertDatabaseCount('provider_verification_requests', 1);
        $this->expectException(QueryException::class);
        DB::table('provider_verification_requests')->insert(['provider_id' => $request->provider_id, 'status' => 'pending', 'professional_details' => 'Duplicate', 'submitted_at' => now()]);
    }

    public function test_admin_can_reject_resubmission_can_be_approved_and_conflicting_decisions_fail(): void
    {
        $request = $this->pending();
        $admin = $this->admin();
        $this->actingAs($admin)->post('/admin/verification/'.$request->id.'/reject', $this->decision('pending'))->assertRedirect();
        $this->assertSame('rejected', $request->fresh()->status);
        $this->actingAs($request->provider)->get('/provider/verification')->assertSee($this->decision('pending')['reason']);
        $this->post('/provider/verification', ['professional_details' => str_repeat('Updated training and service skills. ', 3)])->assertRedirect();
        $next = ProviderVerificationRequest::latest('id')->firstOrFail();
        $this->actingAs($admin)->post('/admin/verification/'.$next->id.'/approve', $this->decision('pending'))->assertRedirect();
        $this->postJson('/admin/verification/'.$next->id.'/reject', $this->decision('pending'))->assertUnprocessable();
        $this->assertSame($admin->id, $next->fresh()->reviewed_by);
        $this->assertNotNull($next->fresh()->reviewed_at);
        $this->assertDatabaseCount('admin_audit_logs', 2);
        $this->get('/admin/providers/'.$next->provider_id)->assertSee('Verified');
        $this->actingAs($next->provider)->postJson('/provider/verification', ['professional_details' => str_repeat('Another training request. ', 3)])->assertUnprocessable();
    }

    public function test_only_providers_submit_only_admins_review_and_suspended_provider_is_ineligible(): void
    {
        $request = $this->pending();
        $this->actingAs(User::factory()->create())->post('/provider/verification', [])->assertForbidden();
        $this->actingAs($request->provider)->post('/admin/verification/'.$request->id.'/approve', $this->decision('pending'))->assertForbidden();
        $this->actingAs($admin = $this->admin())->postJson('/admin/verification/'.$request->id.'/reject', $this->decision('pending', ['reason' => '']))->assertUnprocessable();
        $request->provider->forceFill(['account_status' => 'suspended'])->save();
        $this->post('/admin/verification/'.$request->id.'/approve', $this->decision('pending'))->assertForbidden();
        $this->assertSame('pending', $request->fresh()->status);
    }

    public function test_invalid_files_and_details_are_rejected_and_orphan_files_are_removed(): void
    {
        Storage::fake('verification');
        $provider = User::factory()->create(['account_type' => 'provider']);
        $this->actingAs($provider);
        foreach ([UploadedFile::fake()->create('malware.exe', 10), UploadedFile::fake()->create('large.pdf', 4097, 'application/pdf')] as $file) {
            $this->post('/provider/verification', ['professional_details' => str_repeat('Professional experience. ', 4), 'evidence' => $file])->assertSessionHasErrors('evidence');
        }
        $this->post('/provider/verification', ['professional_details' => ['array']])->assertSessionHasErrors('professional_details');
        $this->pending($provider);
        $this->post('/provider/verification', ['professional_details' => str_repeat('Professional experience. ', 4), 'evidence' => UploadedFile::fake()->create('training.pdf', 10, 'application/pdf')])->assertSessionHasErrors();
        $this->assertCount(0, Storage::disk('verification')->allFiles());
    }

    public function test_review_audit_database_failure_returns_safe_error_and_rolls_back(): void
    {
        $request = $this->pending();
        AdminAuditLog::creating(fn () => DB::statement('INSERT INTO intentionally_missing_audit_test_table VALUES (1)'));
        try {
            $this->actingAs($this->admin())->postJson('/admin/verification/'.$request->id.'/approve', $this->decision('pending'))
                ->assertUnprocessable()->assertJsonValidationErrors('operation')->assertDontSee('intentionally_missing');
        } finally {
            AdminAuditLog::flushEventListeners();
        }
        $this->assertSame('pending', $request->fresh()->status);
        $this->assertNull($request->fresh()->reviewed_at);
        $this->assertDatabaseCount('admin_audit_logs', 0);
    }
}
