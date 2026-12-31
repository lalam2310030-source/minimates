<?php

namespace Tests\Feature\AdminModeration;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\AdminManagement\ManagementFixtures;
use Tests\TestCase;

class TaskModerationTest extends TestCase
{
    use ManagementFixtures, RefreshDatabase;

    public function test_hidden_task_is_removed_from_discovery_and_rejects_new_bids(): void
    {
        $customer = User::factory()->create();
        $post = $customer->biddingPosts()->create(['title' => 'Moderation plumbing request', 'description' => 'Repair the pipes in the kitchen.', 'category' => 'plumbing', 'location' => 'Dhaka', 'budget_min' => 500, 'budget_max' => 2000, 'preferred_date' => today()->addDays(3), 'bidding_deadline' => now()->addDay()]);
        $this->actingAs($this->admin())->post('/admin/tasks/'.$post->id.'/hide', $this->decision('visible'))->assertRedirect();
        $this->assertSame('open', $post->fresh()->status);
        $this->assertSame('hidden', $post->fresh()->moderation_status);
        $provider = User::factory()->create(['account_type' => 'provider']);
        $this->actingAs($provider)->get('/provider/tasks')->assertDontSee($post->title);
        $this->get('/provider/tasks/'.$post->id)->assertNotFound();
        $this->postJson('/provider/tasks/'.$post->id.'/bids', ['amount' => 1000, 'message' => 'I can repair these kitchen pipes.'])->assertUnprocessable();
        $this->actingAs($customer)->get('/customer/bidding-posts/'.$post->id)->assertOk();
        $this->assertDatabaseCount('bids', 0);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'task_hidden', 'target_id' => $post->id]);
    }

    public function test_moderation_preserves_assignment_progress_and_closed_lifecycle_when_restored(): void
    {
        $a = $this->ready('in_progress');
        $before = $a->getRawOriginal();
        $deadline = $a->post->bidding_deadline;
        $admin = $this->admin();
        $this->actingAs($admin)->post('/admin/tasks/'.$a->post_id.'/hide', $this->decision('visible'))->assertRedirect();
        $this->actingAs($a->provider)->get('/provider/assignments/'.$a->id.'/progress')->assertOk();
        $this->actingAs($a->post->customer)->get('/customer/assignments/'.$a->id.'/progress')->assertOk();
        $this->actingAs($admin)->post('/admin/tasks/'.$a->post_id.'/restore', $this->decision('hidden'))->assertRedirect();
        $this->assertSame($before, $a->fresh()->getRawOriginal());
        $this->assertSame('closed', $a->post->fresh()->status);
        $this->assertEquals($deadline, $a->post->fresh()->bidding_deadline);
        $this->assertDatabaseCount('admin_audit_logs', 2);
    }

    public function test_moderation_requires_admin_reason_confirmation_and_correct_state(): void
    {
        $a = $this->assignment();
        $this->actingAs($a->provider)->post('/admin/tasks/'.$a->post_id.'/hide', $this->decision('visible'))->assertForbidden();
        $this->actingAs($this->admin())->postJson('/admin/tasks/'.$a->post_id.'/hide', $this->decision('visible', ['reason' => '']))->assertUnprocessable();
        $this->postJson('/admin/tasks/'.$a->post_id.'/restore', $this->decision('visible'))->assertUnprocessable();
        $this->post('/admin/tasks/'.$a->post_id.'/hide', $this->decision('visible'))->assertRedirect();
        $this->postJson('/admin/tasks/'.$a->post_id.'/hide', $this->decision('visible'))->assertUnprocessable();
        $this->get('/admin/tasks?moderation=hidden')->assertSee($a->post->title);
        $this->get('/admin/tasks/'.$a->post_id)->assertSee('task hidden');
        $this->assertDatabaseCount('admin_audit_logs', 1);
    }
}
