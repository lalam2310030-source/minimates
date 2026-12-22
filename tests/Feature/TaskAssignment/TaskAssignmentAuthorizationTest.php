<?php

namespace Tests\Feature\TaskAssignment;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TaskAssignmentAuthorizationTest extends TestCase
{
    use AssignmentFixtures, RefreshDatabase;

    public function test_guests_roles_and_nonowners_cannot_read_or_acknowledge_private_assignments(): void
    {
        $assignment = $this->assignment();
        $index = route('provider.assignments.index');
        $show = route('provider.assignments.show', $assignment->id);
        $customer = route('customer.assignments.show', $assignment->id);
        $ack = route('provider.assignments.acknowledge', $assignment->id);
        foreach ([$index, $show, $customer] as $url) {
            $this->get($url)->assertRedirect(route('login'));
        }
        $this->post($ack, ['confirmed' => 1])->assertRedirect(route('login'));
        foreach (['customer', 'admin'] as $role) {
            $this->actingAs(User::factory()->create(['account_type' => $role]));
            $this->get($index)->assertForbidden();
            $this->get($show)->assertForbidden();
            $this->post($ack, ['confirmed' => 1])->assertForbidden();
        }
        $this->actingAs(User::factory()->create(['account_type' => 'provider']))->get($index)->assertOk()->assertDontSee($assignment->post->title);
        $this->get($show)->assertForbidden();
        $this->post($ack, ['confirmed' => 1, 'provider_id' => $assignment->provider_id])->assertForbidden();
        $this->get($customer)->assertForbidden();
        $this->actingAs(User::factory()->create(['account_type' => 'customer']))->get($customer)->assertForbidden();
        $this->assertNull($assignment->fresh()->acknowledged_at);
    }

    public function test_acknowledgement_requires_confirmation_post_csrf_and_existing_numeric_id(): void
    {
        $assignment = $this->assignment();
        $this->actingAs($assignment->provider);
        $url = route('provider.assignments.acknowledge', $assignment->id);
        $this->post($url)->assertSessionHasErrors('confirmed');
        $this->get($url)->assertStatus(405);
        $this->get('/provider/assignments/no')->assertNotFound();
        $this->get('/provider/assignments/999999')->assertNotFound();
        $this->post('/provider/assignments/999999/acknowledge', ['confirmed' => 1])->assertNotFound();
        $this->app->instance('env', 'local');
        $this->post($url, ['confirmed' => 1])->assertStatus(419);
        $this->assertNull($assignment->fresh()->acknowledged_at);
    }
}
