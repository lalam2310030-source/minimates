<?php

namespace Tests\Feature\ProviderBidding;

use App\Features\ProviderBidding\BidService;
use App\Models\Bid;
use App\Models\BiddingPost;
use App\Models\PlatformCommissionSetting;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ProviderBiddingTest extends TestCase
{
    use RefreshDatabase;

    private function provider(): User
    {
        return User::factory()->create(['account_type' => 'provider']);
    }

    private function task(array $overrides = []): BiddingPost
    {
        $task = new BiddingPost;
        $task->forceFill(array_replace([
            'customer_id' => User::factory()->create()->id, 'title' => 'Repair the kitchen plumbing',
            'category' => 'plumbing', 'description' => 'Repair a leaking tap and inspect the kitchen pipes.',
            'location' => 'Dhanmondi, Dhaka', 'budget_min' => 500, 'budget_max' => 1500,
            'preferred_date' => today()->addDays(3), 'bidding_deadline' => now()->addDay(), 'status' => 'open',
        ], $overrides))->save();

        return $task;
    }

    private function input(array $overrides = []): array
    {
        return array_replace(['commission_policy_id' => PlatformCommissionSetting::latest('id')->value('id'), 'amount' => '1250.50', 'message' => 'I will bring the tools and repair your kitchen plumbing.'], $overrides);
    }

    private function submit(User $provider, BiddingPost $task, array $overrides = []): Bid
    {
        $this->actingAs($provider)->post(route('provider.bids.store', $task->id), $this->input($overrides))
            ->assertSessionHasNoErrors()->assertRedirect();

        return $provider->bids()->where('post_id', $task->id)->sole();
    }

    public function test_provider_can_follow_task_link_submit_and_view_their_proposal(): void
    {
        $task = $this->task();
        $provider = $this->provider();
        $this->actingAs($provider)->get(route('provider.tasks.show', $task->id))->assertOk()->assertSee('Submit Proposal');
        $this->get(route('provider.bids.create', $task->id))->assertOk()->assertViewIs('features.provider-bidding.create')
            ->assertSee($task->title)->assertSee('name="_token"', false)->assertSee('provider-bidding.css')->assertSee('provider-bidding.js');
        $this->post(route('provider.bids.store', $task->id), $this->input())->assertRedirect(route('provider.bids.show', Bid::sole()->id));
        $bid = Bid::sole();
        $this->assertDatabaseHas('bids', ['id' => $bid->id, 'post_id' => $task->id, 'provider_id' => $provider->id, 'amount' => '1250.50', 'status' => 'submitted']);
        $this->get(route('provider.bids.show', $bid->id))->assertOk()->assertSee('BDT 1,250.50')->assertSee('Withdraw Bid');
        $this->get(route('provider.bids.index'))->assertOk()->assertSee($this->input()['message'])->assertSee('Customer budget')->assertSee('View Details');
        $this->get(route('provider.tasks.show', $task->id))->assertSee('View Your Proposal')->assertDontSee('Submit Proposal');
    }

    public function test_all_new_endpoints_require_login_and_provider_role(): void
    {
        $task = $this->task();
        $bid = $this->provider()->bids()->create($this->input() + ['post_id' => $task->id, 'status' => 'submitted']);
        $getUrls = [route('provider.bids.create', $task->id), route('provider.bids.show', $bid->id)];
        foreach ($getUrls as $url) {
            $this->get($url)->assertRedirect(route('login'));
        }
        $this->post(route('provider.bids.store', $task->id), $this->input())->assertRedirect(route('login'));
        $this->patch(route('provider.bids.withdraw', $bid->id))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create());
        foreach ($getUrls as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->post(route('provider.bids.store', $task->id), $this->input())->assertForbidden();
        $this->patch(route('provider.bids.withdraw', $bid->id))->assertForbidden();
        $this->assertDatabaseCount('bids', 1);
    }

    public function test_task_eligibility_is_checked_again_at_submission_and_withdrawal(): void
    {
        $this->travelTo(now()->startOfSecond());
        foreach ([['status' => 'closed'], ['status' => 'cancelled'], ['bidding_deadline' => now()], ['bidding_deadline' => now()->subSecond()], ['preferred_date' => today()->subDay()], ['customer_id' => $this->provider()->id]] as $changes) {
            $provider = $this->provider();
            $task = $this->task();
            $this->actingAs($provider)->get(route('provider.bids.create', $task->id))->assertOk();
            $task->forceFill($changes)->save();
            $this->post(route('provider.bids.store', $task->id), $this->input())->assertSessionHasErrors('task');
            $this->assertSame(0, $provider->bids()->count());
            $bid = $provider->bids()->create($this->input() + ['post_id' => $task->id, 'status' => 'submitted']);
            $this->patch(route('provider.bids.withdraw', $bid->id))->assertSessionHasErrors('bid');
            $this->assertSame('submitted', $bid->fresh()->status);
            $this->get(route('provider.bids.show', $bid->id))->assertOk()->assertDontSee('Withdraw Bid');
        }
    }

    public function test_same_day_service_with_a_future_deadline_is_eligible(): void
    {
        $this->travelTo(now()->setTime(12, 0));
        $bid = $this->submit($this->provider(), $this->task(['preferred_date' => today(), 'bidding_deadline' => now()->addHour()]));
        $this->patch(route('provider.bids.withdraw', $bid->id))->assertSessionHasNoErrors();
        $this->assertSame('withdrawn', $bid->fresh()->status);
    }

    #[DataProvider('invalidInput')]
    public function test_invalid_input_is_rejected_without_storing_a_bid(array $overrides, string $field): void
    {
        $task = $this->task();
        $this->actingAs($this->provider())->from(route('provider.bids.create', $task->id))
            ->post(route('provider.bids.store', $task->id), $this->input($overrides))
            ->assertRedirect(route('provider.bids.create', $task->id))->assertSessionHasErrors($field);
        $this->get(route('provider.bids.create', $task->id))->assertOk();
        $this->assertDatabaseCount('bids', 0);
    }

    public static function invalidInput(): array
    {
        return [
            'missing amount' => [['amount' => null], 'amount'], 'zero' => [['amount' => 0], 'amount'],
            'negative' => [['amount' => -1], 'amount'], 'text amount' => [['amount' => 'invalid'], 'amount'],
            'array amount' => [['amount' => ['invalid']], 'amount'], 'too large' => [['amount' => '100000000.00'], 'amount'],
            'fraction of poisha' => [['amount' => '1.234'], 'amount'], 'scientific notation' => [['amount' => '1e3'], 'amount'],
            'missing message' => [['message' => null], 'message'], 'whitespace' => [['message' => '   '], 'message'],
            'short message' => [['message' => 'Too short'], 'message'], 'array message' => [['message' => ['invalid']], 'message'],
            'long message' => [['message' => str_repeat('a', 2001)], 'message'],
        ];
    }

    public function test_positive_prices_outside_customer_budget_are_allowed_and_flagged(): void
    {
        $task = $this->task();
        foreach (['0.01', '99999999.99'] as $amount) {
            $bid = $this->submit($this->provider(), $task, ['amount' => $amount]);
            $this->get(route('provider.bids.show', $bid->id))->assertOk()->assertSee('outside the customer');
        }
    }

    public function test_request_identity_and_status_fields_cannot_override_the_authenticated_provider(): void
    {
        $provider = $this->provider();
        $other = $this->provider();
        $task = $this->task();
        $otherTask = $this->task();
        $bid = $this->submit($provider, $task, ['provider_id' => $other->id, 'post_id' => $otherTask->id, 'status' => 'withdrawn', 'id' => 98765]);
        $this->assertSame($provider->id, $bid->provider_id);
        $this->assertSame($task->id, $bid->post_id);
        $this->assertSame('submitted', $bid->status);
        $this->assertNotSame(98765, $bid->id);
    }

    public function test_duplicate_submission_and_resubmission_after_withdrawal_are_rejected(): void
    {
        $provider = $this->provider();
        $task = $this->task();
        $bid = $this->submit($provider, $task);
        $this->get(route('provider.bids.create', $task->id))->assertRedirect(route('provider.bids.show', $bid->id));
        $this->post(route('provider.bids.store', $task->id), $this->input(['amount' => 1]))->assertSessionHasErrors('bid');
        $this->assertSame('1250.50', $bid->fresh()->amount);
        $this->patch(route('provider.bids.withdraw', $bid->id))->assertSessionHasNoErrors();
        $this->post(route('provider.bids.store', $task->id), $this->input())->assertSessionHasErrors('bid');
        $this->assertDatabaseCount('bids', 1);
        $this->assertSame('withdrawn', $bid->fresh()->status);
    }

    public function test_database_unique_constraint_independently_prevents_duplicate_rows(): void
    {
        $provider = $this->provider();
        $task = $this->task();
        $this->submit($provider, $task);
        $this->expectException(UniqueConstraintViolationException::class);
        $provider->bids()->create($this->input() + ['post_id' => $task->id]);
    }

    public function test_provider_cannot_view_or_withdraw_another_providers_private_bid(): void
    {
        $bid = $this->submit($this->provider(), $this->task(), ['message' => 'A private proposal only the owner and task customer can see.']);
        $this->actingAs($this->provider())->get(route('provider.bids.show', $bid->id))->assertNotFound();
        $this->patch(route('provider.bids.withdraw', $bid->id))->assertNotFound();
        $this->get(route('provider.bids.index', ['provider_id' => $bid->provider_id]))->assertOk()->assertDontSee($bid->message);
        $this->assertSame('submitted', $bid->fresh()->status);
    }

    public function test_withdrawal_preserves_the_bid_and_rejects_repeated_withdrawal(): void
    {
        $task = $this->task();
        $bid = $this->submit($this->provider(), $task);
        $created = $bid->created_at->toDateTimeString();
        $this->patch(route('provider.bids.withdraw', $bid->id))->assertRedirect(route('provider.bids.show', $bid->id))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('bids', ['id' => $bid->id, 'status' => 'withdrawn', 'amount' => '1250.50', 'created_at' => $created]);
        $this->patch(route('provider.bids.withdraw', $bid->id))->assertSessionHasErrors('bid');
        $this->assertDatabaseCount('bids', 1);
        $this->assertSame('open', $task->fresh()->status);
        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_own_customer_can_see_all_received_bid_statuses_without_private_contact_details(): void
    {
        $task = $this->task();
        $provider = $this->provider();
        $bid = $this->submit($provider, $task);
        $withdrawn = $this->submit($this->provider(), $task, ['message' => 'This proposal was withdrawn but its history remains.']);
        $this->patch(route('provider.bids.withdraw', $withdrawn->id))->assertSessionHasNoErrors();
        $this->actingAs($task->customer)->get(route('bidding-posts.show', $task->id))->assertOk()
            ->assertSee($provider->name)->assertSee($bid->message)->assertSee($withdrawn->message)->assertSee('Withdrawn')
            ->assertSee('1 submitted')->assertDontSee($provider->email)->assertDontSee($provider->phone)
            ->assertViewHas('task', fn ($post) => $post->submitted_bids_count === 1);
        $this->get(route('bidding-posts.index'))->assertSee(route('bidding-posts.show', $task->id));
    }

    public function test_customer_received_bids_are_owner_only_and_paginated(): void
    {
        $task = $this->task();
        for ($i = 0; $i < 11; $i++) {
            $this->submit($this->provider(), $task, ['message' => 'Proposal number '.$i.' with a detailed offer.']);
        }
        $this->actingAs($task->customer)->get(route('bidding-posts.show', $task->id))->assertOk()
            ->assertViewHas('bids', fn ($bids) => $bids->count() === 10 && $bids->total() === 11)->assertSee('Next');
        $this->get(route('bidding-posts.show', ['post' => $task->id, 'page' => 2]))->assertSee('Proposal number 0')->assertSee('Previous');
        $this->actingAs(User::factory()->create())->get(route('bidding-posts.show', $task->id))->assertNotFound();
        $this->actingAs($this->provider())->get(route('bidding-posts.show', $task->id))->assertForbidden();
        $this->post(route('logout'));
        $this->get(route('bidding-posts.show', $task->id))->assertRedirect(route('login'));
    }

    public function test_dashboard_and_customer_counts_change_after_submit_and_withdraw(): void
    {
        $provider = $this->provider();
        $task = $this->task();
        $this->actingAs($provider)->get(route('provider.dashboard'))->assertViewHas('stats', fn ($stats) => $stats['Total bids'] === 0);
        $bid = $this->submit($provider, $task);
        $this->get(route('provider.dashboard'))->assertViewHas('stats', fn ($stats) => $stats['Total bids'] === 1 && $stats['Submitted bids'] === 1 && $stats['Withdrawn bids'] === 0);
        $this->patch(route('provider.bids.withdraw', $bid->id))->assertSessionHasNoErrors();
        $this->get(route('provider.dashboard'))->assertViewHas('stats', fn ($stats) => $stats['Total bids'] === 1 && $stats['Submitted bids'] === 0 && $stats['Withdrawn bids'] === 1);
        $this->actingAs($task->customer)->get(route('bidding-posts.show', $task->id))->assertViewHas('task', fn ($post) => $post->submitted_bids_count === 0);
    }

    public function test_missing_tasks_and_bids_return_404(): void
    {
        $this->actingAs($this->provider());
        $this->get(route('provider.bids.create', 999999))->assertNotFound();
        $this->post(route('provider.bids.store', 999999), $this->input())->assertNotFound();
        $this->get(route('provider.bids.show', 999999))->assertNotFound();
        $this->patch(route('provider.bids.withdraw', 999999))->assertNotFound();
    }

    public function test_both_writes_require_csrf_and_get_cannot_withdraw(): void
    {
        $task = $this->task();
        $bid = $this->submit($this->provider(), $task);
        $this->get(route('provider.bids.withdraw', $bid->id))->assertStatus(405);
        $this->app->instance('env', 'local');
        $this->post(route('provider.bids.store', $task->id), $this->input())->assertStatus(419);
        $this->patch(route('provider.bids.withdraw', $bid->id))->assertStatus(419);
        $this->assertSame('submitted', $bid->fresh()->status);
    }

    public function test_proposal_and_task_content_are_escaped_for_both_roles(): void
    {
        $task = $this->task(['title' => '<script>alert("title")</script>']);
        $provider = $this->provider();
        $this->actingAs($provider)->get(route('provider.bids.create', $task->id))->assertSee('&lt;script&gt;', false)->assertDontSee('<script>alert', false);
        $bid = $this->submit($provider, $task, ['message' => '<img src=x onerror=alert("proposal")> This is a malicious message.']);
        $this->get(route('provider.bids.show', $bid->id))->assertDontSee('<img src=x', false)->assertSee('&lt;img', false);
        $this->get(route('provider.bids.index'))->assertDontSee('<img src=x', false);
        $this->actingAs($task->customer)->get(route('bidding-posts.show', $task->id))->assertDontSee('<script>alert', false)->assertDontSee('<img src=x', false)->assertSee('&lt;img', false);
    }

    public function test_customer_close_and_withdrawn_bids_keep_existing_edit_protection(): void
    {
        $task = $this->task();
        $bid = $this->submit($this->provider(), $task);
        $this->patch(route('provider.bids.withdraw', $bid->id))->assertSessionHasNoErrors();
        $this->assertFalse($task->fresh()->canEdit());
        $this->actingAs($task->customer)->post(route('bidding-posts.store'), ['action' => 'closed', 'post_id' => $task->id])->assertSessionHasNoErrors();
        $this->assertSame('closed', $task->fresh()->status);
        $this->get(route('bidding-posts.show', $task->id))->assertOk()->assertSee('Withdrawn');
        $this->assertFalse($task->fresh()->canReopen());
    }

    public function test_service_also_rejects_customers_when_called_directly(): void
    {
        $this->expectException(HttpException::class);
        app(BidService::class)->submit(User::factory()->create(), $this->task()->id, $this->input());
    }
}
