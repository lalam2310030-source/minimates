<?php

namespace Tests\Feature\Disputes;

use App\Features\AdminDisputes\AdminDisputeService;
use App\Models\DisputeMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DisputePrivacyTest extends TestCase
{
    use DisputeFixtures, RefreshDatabase;

    public function test_only_participants_and_admins_can_read_and_internal_notes_stay_private(): void
    {
        $case = $this->case();
        $admin = $this->admin();
        app(AdminDisputeService::class)->act($admin, $case->id, 'note', $this->decision($case, ['reason' => 'Private investigation strategy, visible only to administrators.']));
        foreach ([$case->complainant, $case->respondent] as $party) {
            $this->actingAs($party)->get('/disputes/'.$case->id)->assertOk()->assertDontSee('Private investigation strategy')->assertDontSee('dispute note');
            $this->get('/disputes')->assertSee($case->subject);
        }
        foreach (['customer', 'provider'] as $role) {
            $this->actingAs(User::factory()->create(['account_type' => $role]))->get('/disputes/'.$case->id)->assertForbidden();
            $this->get('/disputes')->assertDontSee($case->subject);
            $this->post('/disputes/'.$case->id.'/responses', ['message' => 'Unauthorized response', 'expected_version' => 1])->assertForbidden();
        }
        $this->actingAs($admin)->get('/admin/disputes/'.$case->id)->assertSee('Private investigation strategy');
        $this->get('/disputes/'.$case->id)->assertForbidden();
    }

    public function test_responses_use_actual_author_and_requested_party_response_returns_case_to_review(): void
    {
        $case = $this->case();
        $service = app(AdminDisputeService::class);
        $admin = $this->admin();
        $service->act($admin, $case->id, 'review', $this->decision($case));
        $service->act($admin, $case->id, 'request-response', $this->decision($case, ['response_party' => 'respondent']));
        $this->actingAs($case->respondent)->post('/disputes/'.$case->id.'/responses', ['expected_version' => $case->fresh()->version, 'message' => '<script>Here is my account of the service problem.</script>', 'author_id' => $admin->id, 'visibility' => 'internal'])->assertRedirect();
        $response = DisputeMessage::sole();
        $this->assertSame($case->respondent_id, $response->author_id);
        $this->assertSame('shared', $response->visibility);
        $this->assertSame('under_review', $case->fresh()->status);
        $this->assertNull($case->fresh()->response_requested_from);
        $this->actingAs($case->complainant)->get('/disputes/'.$case->id)->assertSee('&lt;script&gt;', false)->assertDontSee('<script>Here', false);
    }

    public function test_invalid_and_stale_responses_are_rejected_and_suspended_sessions_blocked(): void
    {
        $case = $this->case();
        $this->actingAs($case->complainant);
        foreach ([['message' => ''], ['message' => ['array']], ['message' => str_repeat('x', 4001)], ['expected_version' => -1]] as $bad) {
            $this->postJson('/disputes/'.$case->id.'/responses', array_replace(['message' => 'A valid service response.', 'expected_version' => 0], $bad))->assertUnprocessable();
        }
        $this->post('/disputes/'.$case->id.'/responses', ['message' => 'A valid service response.', 'expected_version' => 0])->assertRedirect();
        $this->postJson('/disputes/'.$case->id.'/responses', ['message' => 'Repeated service response.', 'expected_version' => 0])->assertUnprocessable();
        $case->complainant->forceFill(['account_status' => 'suspended'])->save();
        $this->getJson('/disputes/'.$case->id)->assertForbidden();
        $this->assertGuest();
    }

    public function test_guest_access_csrf_and_dashboard_integration(): void
    {
        $case = $this->case();
        $this->get('/disputes/'.$case->id)->assertRedirect(route('login'));
        $this->actingAs($case->complainant)->get('/customer/dashboard')->assertSee($case->subject)->assertSee('My Disputes');
        $this->actingAs($case->respondent)->get('/provider/dashboard')->assertSee($case->subject)->assertSee('My Disputes');
        $this->app->instance('env', 'local');
        foreach (['/disputes', '/disputes/'.$case->id.'/responses', '/disputes/'.$case->id.'/evidence'] as $url) {
            $this->post($url)->assertStatus(419);
        }
    }
}
