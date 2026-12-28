<?php

/*
 * Feature: BiddingPosts / Regression tests.
 * How it works: Uses isolated Laravel requests and assertions to verify this feature's permitted and rejected workflows.
 */

namespace Tests\Feature\BiddingPosts;

use App\Models\Bid;
use App\Models\BiddingPost;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BiddingPostsTest extends TestCase
{
    use RefreshDatabase;

    private function postData(): array
    {
        return [
            'action' => 'save', 'title' => 'Help clean my apartment', 'category' => 'cleaning',
            'description' => 'Please clean the kitchen and both bedrooms thoroughly.',
            'location' => 'Dhaka', 'budget_min' => '500.00', 'budget_max' => '1500.00',
            'preferred_date' => now()->addDays(3)->format('Y-m-d'),
            'bidding_deadline' => now()->addDay()->format('Y-m-d\TH:i'),
        ];
    }

    private function createPost(User $user): BiddingPost
    {
        $this->actingAs($user)->post('/customer/bidding-posts', $this->postData())
            ->assertRedirect(route('bidding-posts.index'))->assertSessionHasNoErrors();

        return $user->biddingPosts()->latest('id')->firstOrFail();
    }

    public function test_customer_can_create_edit_close_and_cancel_own_posts(): void
    {
        $user = User::factory()->create();
        $post = $this->createPost($user);
        $this->get('/customer/bidding-posts')->assertOk()->assertSee($post->title)
            ->assertSee('assets/css/features/dashboard-theme/dashboard-theme.css', false)
            ->assertSee('dashboard-workspace', false)->assertSee('data-dashboard-menu', false);
        $this->get('/customer/bidding-posts?edit='.$post->id)->assertOk();
        $this->post('/customer/bidding-posts', array_replace($this->postData(), [
            'post_id' => $post->id, 'title' => 'Updated cleaning request',
        ]))->assertSessionHasNoErrors();
        $this->assertSame('Updated cleaning request', $post->fresh()->title);
        $this->post('/customer/bidding-posts', ['action' => 'closed', 'post_id' => $post->id])->assertSessionHasNoErrors();
        $this->assertSame('closed', $post->fresh()->status);
        $second = $this->createPost($user);
        $this->post('/customer/bidding-posts', ['action' => 'cancelled', 'post_id' => $second->id])->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $second->fresh()->status);
        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_other_customers_cannot_read_or_modify_a_post(): void
    {
        $post = $this->createPost(User::factory()->create());
        $this->actingAs(User::factory()->create());
        $this->get('/customer/bidding-posts')->assertDontSee($post->title);
        $this->get('/customer/bidding-posts?edit='.$post->id)->assertNotFound();
        $this->post('/customer/bidding-posts', ['action' => 'closed', 'post_id' => $post->id])->assertNotFound();
        $this->post('/customer/bidding-posts', $this->postData() + ['post_id' => $post->id])->assertNotFound();
        $this->assertSame('open', $post->fresh()->status);
    }

    public function test_expired_closed_and_bid_receiving_posts_cannot_be_edited(): void
    {
        $user = User::factory()->create();
        $post = $this->createPost($user);
        Bid::create([
            'post_id' => $post->id, 'provider_id' => User::factory()->create(['account_type' => 'provider'])->id,
            'amount' => 1000, 'message' => 'I can help.', 'status' => 'submitted',
        ]);
        $this->post('/customer/bidding-posts', $this->postData() + ['post_id' => $post->id])->assertSessionHasErrors('post_id');
        $post = $this->createPost($user);
        $post->update(['bidding_deadline' => now()->subMinute()]);
        $this->get('/customer/bidding-posts?edit='.$post->id)->assertNotFound();
        $this->post('/customer/bidding-posts', $this->postData() + ['post_id' => $post->id])->assertSessionHasErrors('post_id');
        $post->status = 'closed';
        $post->save();
        $this->post('/customer/bidding-posts', ['action' => 'cancelled', 'post_id' => $post->id])->assertSessionHasErrors('post_id');
    }

    public function test_invalid_budget_and_dates_are_rejected(): void
    {
        $this->actingAs(User::factory()->create())->post('/customer/bidding-posts', array_replace($this->postData(), [
            'budget_max' => '100', 'preferred_date' => now()->subDay()->format('Y-m-d'),
            'bidding_deadline' => now()->subHour()->format('Y-m-d\TH:i'),
        ]))->assertSessionHasErrors(['budget_max', 'preferred_date', 'bidding_deadline']);
        $this->assertDatabaseCount('bidding_posts', 0);
    }

    public function test_customers_can_create_and_edit_posts_for_each_car_service(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        foreach (['car-wash', 'car-repair', 'car-painting'] as $category) {
            $this->post('/customer/bidding-posts', array_replace($this->postData(), ['category' => $category]))
                ->assertRedirect(route('bidding-posts.index'))->assertSessionHasNoErrors();
            $post = $user->biddingPosts()->latest('id')->firstOrFail();
            $this->assertSame($category, $post->category);
            $this->get('/customer/bidding-posts?edit='.$post->id)->assertOk();
            $this->post('/customer/bidding-posts', array_replace($this->postData(), [
                'post_id' => $post->id, 'category' => $category, 'title' => 'Updated car service request',
            ]))->assertRedirect(route('bidding-posts.index'))->assertSessionHasNoErrors();
            $this->assertSame('Updated car service request', $post->fresh()->title);
        }
    }

    public function test_customer_can_reverse_a_closure_before_the_deadline(): void
    {
        $post = $this->createPost(User::factory()->create());
        foreach (['closed', 'cancelled'] as $status) {
            $this->post('/customer/bidding-posts', ['action' => $status, 'post_id' => $post->id])
                ->assertSessionHas('status', 'Post #'.$post->id.' '.$status.' successfully.');
            $this->get('/customer/bidding-posts')->assertSee('Reopen post');
            $this->post('/customer/bidding-posts', ['action' => 'reopen', 'post_id' => $post->id])
                ->assertRedirect(route('bidding-posts.index'))->assertSessionHasNoErrors();
            $this->assertSame('open', $post->fresh()->status);
        }
        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_reopening_rejects_other_owners_expired_posts_and_posts_with_offers(): void
    {
        $owner = User::factory()->create();
        $post = $this->createPost($owner);
        $post->status = 'closed';
        $post->save();
        $this->actingAs(User::factory()->create())->post('/customer/bidding-posts', ['action' => 'reopen', 'post_id' => $post->id])->assertNotFound();
        $this->actingAs($owner);
        Bid::create(['post_id' => $post->id, 'provider_id' => User::factory()->create(['account_type' => 'provider'])->id, 'amount' => 500, 'message' => 'An offer', 'status' => 'submitted']);
        $this->post('/customer/bidding-posts', ['action' => 'reopen', 'post_id' => $post->id])->assertSessionHasErrors('post_id');
        $expired = $this->createPost($owner);
        $expired->status = 'cancelled';
        $expired->bidding_deadline = now()->subMinute();
        $expired->save();
        $this->post('/customer/bidding-posts', ['action' => 'reopen', 'post_id' => $expired->id])->assertSessionHasErrors('post_id');
        $this->assertSame('closed', $post->fresh()->status);
        $this->assertSame('cancelled', $expired->fresh()->status);
    }
}
