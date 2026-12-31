<?php

namespace Tests\Feature;

use App\Features\Payments\FinanceLocks;
use App\Features\TaskAssignment\TaskAssignmentService;
use App\Features\TaskProgress\TaskProgressService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Feature\TaskProgress\ProgressFixtures;
use Tests\TestCase;

class CompletionReviewTest extends TestCase
{
    use ProgressFixtures, RefreshDatabase;

    public function test_review_requires_customer_confirmed_completion_and_preserves_payment_eligibility(): void
    {
        $assignment = $this->ready('selected');
        $customer = $assignment->post->customer;
        $provider = $assignment->provider;
        $other = User::factory()->create(['account_type' => 'customer']);
        $create = route('reviews.create', $assignment->id);
        $store = route('reviews.store', $assignment->id);
        $data = ['rating' => 5, 'comment' => 'Excellent work'];

        $this->actingAs($customer)->get($create)->assertForbidden();
        $this->post($store, $data)->assertForbidden();
        $this->assertFalse(app('router')->has('customer.bids.complete'));

        $assignment = app(TaskAssignmentService::class)->acknowledge($provider, $assignment->id);
        $assignment = app(TaskProgressService::class)->perform($provider, $assignment->id, 'start', 0);
        $this->get($create)->assertForbidden();
        $assignment = app(TaskProgressService::class)->perform($provider, $assignment->id, 'submitCompletion', 1, 'The plumbing repair is finished and tested.');
        $this->get($create)->assertForbidden();
        $this->post($store, $data)->assertForbidden();
        $this->assertNull($assignment->fresh()->completed_at);

        $assignment = app(TaskProgressService::class)->perform($customer, $assignment->id, 'confirmCompletion', 2);
        $this->assertSame('completed', $assignment->status);
        $this->assertNotNull($assignment->completed_at);
        FinanceLocks::validate($assignment->fresh()->load('post', 'acceptedBid', 'provider'));

        $this->actingAs($other)->get($create)->assertNotFound();
        $this->post($store, $data)->assertNotFound();
        $this->actingAs($customer)->get(route('customer.bids.selection', $assignment->post_id))->assertOk()->assertSee('Rate this provider');
        $this->get($create)->assertOk();
        $this->post($store, $data)->assertRedirect(route('provider.reviews', $provider->id));
        $this->post($store, $data)->assertSessionHasErrors('review');
        $this->assertDatabaseCount('reviews', 1);
        $this->get(route('customer.bids.selection', $assignment->post_id))->assertOk()->assertSee('You have already reviewed this task.');
        $this->actingAs($provider)->get(route('provider.profile.edit'))->assertOk()->assertSee('Excellent work');
        auth()->logout();
        $this->get(route('provider.reviews', $provider->id))->assertOk()->assertSee('Excellent work');
    }

    public function test_review_rejects_completed_status_without_confirmation_timestamp(): void
    {
        $assignment = $this->ready('selected');
        $assignment->update(['status' => 'completed']);
        $this->actingAs($assignment->post->customer);

        $this->get(route('reviews.create', $assignment->id))->assertForbidden();
        $this->post(route('reviews.store', $assignment->id), ['rating' => 5, 'comment' => 'Excellent work'])->assertForbidden();
        $this->assertDatabaseCount('reviews', 0);
        $this->expectException(ValidationException::class);
        FinanceLocks::validate($assignment->fresh()->load('post', 'acceptedBid', 'provider'));
    }
}
