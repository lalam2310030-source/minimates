<?php

namespace Tests\Feature;

use App\Models\TaskAssignment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CompletionReviewTest extends TestCase
{
    use RefreshDatabase;

    private function assignment(): array
    {
        $customer = User::factory()->create();
        $provider = User::factory()->create(['account_type' => 'provider']);
        $task = $customer->biddingPosts()->create([
            'title' => 'Repair kitchen tap', 'category' => 'plumbing', 'description' => 'Repair the leaking kitchen tap and inspect the pipe connections.',
            'location' => 'Dhaka', 'budget_min' => 500, 'budget_max' => 2000,
            'preferred_date' => today()->addDays(3), 'bidding_deadline' => now()->addDay(),
        ]);
        $bid = $provider->bids()->create([
            'post_id' => $task->id, 'amount' => 900, 'message' => 'I can repair this tap safely and check the connections.', 'status' => 'submitted',
        ]);
        $assignment = TaskAssignment::create([
            'post_id' => $task->id, 'accepted_bid_id' => $bid->id, 'provider_id' => $provider->id,
            'selected_at' => now(), 'status' => 'selected',
        ]);

        return [$customer, $provider, User::factory()->create(), $task, $assignment];
    }

    public function test_completion_and_verified_review(): void
    {
        [$customer, $provider, $other, $task, $assignment] = $this->assignment();
        $complete = route('customer.bids.complete', $task->id);
        $store = route('reviews.store', $assignment->id);
        $data = ['rating' => 5, 'comment' => 'Excellent work'];
        $this->actingAs($other)->patch($complete)->assertNotFound();
        $this->actingAs($customer)->post($store, $data)->assertForbidden();
        $this->patch($complete)->assertRedirect(route('customer.bids.selection', $task->id));
        $this->patch($complete)->assertStatus(409);
        $this->get(route('customer.bids.selection', $task->id))->assertOk()->assertSee('Rate this provider');
        $this->get(route('reviews.create', $assignment->id))->assertOk();
        $this->actingAs($other)->post($store, $data)->assertNotFound();
        $this->actingAs($customer)->post($store, $data)->assertRedirect(route('provider.reviews', $provider->id));
        $this->post($store, $data)->assertSessionHasErrors('review');
        $this->assertDatabaseCount('reviews', 1);
        $this->actingAs($provider)->get(route('provider.profile.edit'))->assertOk()->assertSee('Excellent work');
        auth()->logout();
        $this->get(route('provider.reviews', $provider->id))->assertOk()->assertSee('Excellent work');
    }
}
