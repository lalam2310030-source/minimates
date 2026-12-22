<?php

namespace Tests\Feature\Disputes;

use App\Features\Disputes\DisputeService;
use App\Models\DisputeEvidence;
use App\Models\DisputeStatusHistory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DisputeEvidenceTest extends TestCase
{
    use DisputeFixtures, RefreshDatabase;

    public function test_private_evidence_upload_download_and_cross_case_protection(): void
    {
        Storage::fake('dispute-evidence');
        $case = $this->case();
        $this->actingAs($case->complainant)->post('/disputes/'.$case->id.'/evidence', ['expected_version' => 0, 'evidence' => UploadedFile::fake()->create('../../training.pdf', 10, 'application/pdf'), 'uploaded_by' => 999, 'storage_path' => '../../.env'])->assertRedirect();
        $file = DisputeEvidence::sole();
        $this->assertSame($case->complainant_id, $file->uploaded_by);
        $this->assertStringNotContainsString('..', $file->storage_path);
        $this->assertStringNotContainsString('/', $file->original_name);
        Storage::disk('dispute-evidence')->assertExists($file->storage_path);
        foreach ([$case->complainant, $case->respondent, $this->admin()] as $user) {
            $this->actingAs($user)->get('/disputes/'.$case->id.'/evidence/'.$file->id.'?path=../../.env')->assertOk()->assertDownload()->assertHeader('X-Content-Type-Options', 'nosniff');
        }
        $this->actingAs(User::factory()->create())->get('/disputes/'.$case->id.'/evidence/'.$file->id)->assertForbidden();
        $booking = $this->booking($case->complainant);
        $other = app(DisputeService::class)->create($case->complainant, $this->complaint('booking', $booking->id));
        $this->actingAs($case->complainant)->get('/disputes/'.$other->id.'/evidence/'.$file->id)->assertNotFound();
        $this->get('/storage/dispute-evidence/'.$file->storage_path)->assertForbidden();
        $this->assertDatabaseCount('dispute_status_history', 3);
    }

    public function test_mime_size_and_maximum_file_count_are_validated(): void
    {
        Storage::fake('dispute-evidence');
        $this->withoutMiddleware(ThrottleRequests::class);
        $case = $this->case();
        $this->actingAs($case->complainant);
        foreach ([UploadedFile::fake()->create('run.exe', 10), UploadedFile::fake()->create('huge.pdf', 4097, 'application/pdf')] as $file) {
            $this->post('/disputes/'.$case->id.'/evidence', ['expected_version' => 0, 'evidence' => $file])->assertSessionHasErrors('evidence');
        }
        for ($i = 0; $i < 10; $i++) {
            $this->post('/disputes/'.$case->id.'/evidence', ['expected_version' => $i, 'evidence' => UploadedFile::fake()->create('evidence.pdf', 1, 'application/pdf')])->assertRedirect();
        }
        $this->postJson('/disputes/'.$case->id.'/evidence', ['expected_version' => 10, 'evidence' => UploadedFile::fake()->create('extra.pdf', 1, 'application/pdf')])->assertUnprocessable();
        $this->assertDatabaseCount('dispute_evidence', 10);
        $this->assertCount(10, Storage::disk('dispute-evidence')->allFiles());
    }

    public function test_initial_evidence_is_removed_if_case_history_fails(): void
    {
        Storage::fake('dispute-evidence');
        $booking = $this->booking();
        DisputeStatusHistory::creating(fn () => throw new \RuntimeException('History failed'));
        try {
            app(DisputeService::class)->create($booking->customer, $this->complaint('booking', $booking->id), UploadedFile::fake()->create('evidence.pdf', 1, 'application/pdf'));
            $this->fail('Expected failure');
        } catch (\RuntimeException $exception) {
            $this->assertSame('History failed', $exception->getMessage());
        } finally {
            DisputeStatusHistory::flushEventListeners();
        }
        $this->assertDatabaseCount('disputes', 0);
        $this->assertCount(0, Storage::disk('dispute-evidence')->allFiles());
    }

    public function test_upload_history_failure_removes_file_and_rolls_back_metadata_and_version(): void
    {
        Storage::fake('dispute-evidence');
        $case = $this->case();
        DisputeStatusHistory::creating(fn () => throw new \RuntimeException('Upload history failed'));
        try {
            app(DisputeService::class)->upload($case->complainant, $case->id, 0, UploadedFile::fake()->create('evidence.pdf', 1, 'application/pdf'));
            $this->fail('Expected upload failure');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Upload history failed', $exception->getMessage());
        } finally {
            DisputeStatusHistory::flushEventListeners();
        }
        $this->assertSame(0, $case->fresh()->version);
        $this->assertDatabaseCount('dispute_evidence', 0);
        $this->assertDatabaseCount('dispute_status_history', 1);
        $this->assertCount(0, Storage::disk('dispute-evidence')->allFiles());
    }
}
