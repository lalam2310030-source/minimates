<?php

namespace Tests\Feature\BidAcceptance;

use App\Features\BidAcceptance\BidAcceptanceService;
use App\Models\Bid;
use App\Models\BiddingPost;
use App\Models\PlatformCommissionSetting;
use App\Models\TaskAssignment;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BidAcceptanceTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $customer = User::factory()->create();
        $task = $customer->biddingPosts()->create([
            'title' => 'Repair kitchen plumbing', 'category' => 'plumbing',
            'description' => 'Repair the leaking tap and inspect all the kitchen pipes.',
            'location' => 'Dhaka', 'budget_min' => 500, 'budget_max' => 2000,
            'preferred_date' => today()->addDays(3), 'bidding_deadline' => now()->addDay(),
        ]);
        $bids = collect([900, 1100])->map(fn ($amount) => User::factory()->create(['account_type' => 'provider'])->bids()->create([
            'post_id' => $task->id, 'amount' => $amount, 'message' => 'I have the necessary tools and experience to repair this tap.', 'status' => 'submitted',
        ]));

        return [$customer, $task->fresh(), $bids[0], $bids[1]];
    }

    private function accept(BiddingPost $task, Bid $bid, array $input = ['confirmed' => 1])
    {
        return $this->post(route('customer.bids.accept', [$task->id, $bid->id]), $input);
    }

    public function test_owner_can_compare_confirm_and_select_exactly_one_real_bid(): void
    {
        [$customer, $task, $bid, $other] = $this->fixture();
        $this->actingAs($customer)->get(route('customer.bids.index', $task->id))->assertOk()->assertSee('Compare Provider Bids')
            ->assertSee($bid->provider->name)->assertSee('BDT 900.00')->assertSee('Accept Bid')->assertSee('bid-acceptance.css')->assertSee('bid-acceptance.js');
        $this->get(route('customer.bids.confirm', [$task->id, $bid->id]))->assertOk()->assertSee('Confirm Provider Selection')->assertSee('name="_token"', false);
        $this->accept($task, $bid, ['confirmed' => 1, 'provider_id' => $other->provider_id, 'amount' => 1, 'customer_id' => $other->provider_id])
            ->assertSessionHasNoErrors()->assertRedirect(route('customer.bids.selection', $task->id))->assertSessionHas('status', 'Provider selected successfully.');
        $this->assertDatabaseCount('task_assignments', 1);
        $this->assertDatabaseHas('task_assignments', ['post_id' => $task->id, 'accepted_bid_id' => $bid->id, 'provider_id' => $bid->provider_id, 'status' => 'selected']);
        $this->assertSame('900.00', $bid->fresh()->amount);
        $this->assertSame('submitted', $other->fresh()->status);
        $this->assertSame('submitted', $bid->fresh()->status);
        $this->assertSame('closed', $task->fresh()->status);
        $this->assertFalse($task->fresh()->canReceiveBids());
        $this->assertFalse(BiddingPost::available()->whereKey($task->id)->exists());
        $this->get(route('customer.bids.selection', $task->id))->assertOk()->assertSee('BDT 900.00')->assertSee($bid->message)->assertSee('View Selected Provider');
        $this->get(route('customer.bids.index', $task->id))->assertDontSee('Accept Bid</a>', false)->assertSee('Not Selected')->assertSee('Accepted');
        $this->get(route('bidding-posts.show', $task->id))->assertSee('View accepted selection');
        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_guest_provider_and_nonowner_cannot_select_or_manage_bids(): void
    {
        [$customer, $task, $bid] = $this->fixture();
        $urls = [route('customer.bids.index', $task->id), route('customer.bids.confirm', [$task->id, $bid->id]), route('customer.bids.selection', $task->id)];
        foreach ($urls as $url) {
            $this->get($url)->assertRedirect(route('login'));
        }
        $this->accept($task, $bid)->assertRedirect(route('login'));
        $this->actingAs($bid->provider);
        foreach ($urls as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->accept($task, $bid)->assertForbidden();
        $this->actingAs(User::factory()->create());
        foreach ($urls as $url) {
            $this->get($url)->assertNotFound();
        }
        $this->accept($task, $bid)->assertNotFound();
        $this->assertDatabaseCount('task_assignments', 0);
    }

    public static function invalidStates(): array
    {
        return [['withdrawn'], ['closed'], ['cancelled'], ['past_date'], ['invalid_provider']];
    }

    #[DataProvider('invalidStates')]
    public function test_ineligible_states_are_rejected_atomically(string $state): void
    {
        [$customer, $task, $bid] = $this->fixture();
        match ($state) {
            'withdrawn' => $bid->update(['status' => 'withdrawn']),
            'closed', 'cancelled' => $task->forceFill(['status' => $state])->save(),
            'past_date' => $task->forceFill(['preferred_date' => today()->subDay(), 'bidding_deadline' => now()->subDays(2)])->save(),
            'invalid_provider' => $bid->provider->update(['account_type' => 'customer']),
        };
        $this->actingAs($customer);
        $this->accept($task, $bid)->assertSessionHasErrors('bid');
        $this->assertDatabaseCount('task_assignments', 0);
        $this->assertSame($task->status, $task->fresh()->status);
    }

    public function test_mismatched_missing_and_non_numeric_route_ids_are_rejected(): void
    {
        [$customer, $task, $bid] = $this->fixture();
        [, , $foreign] = $this->fixture();
        $this->actingAs($customer);
        $this->accept($task, $foreign)->assertNotFound();
        $this->post(route('customer.bids.accept', [$task->id, 999999]), ['confirmed' => 1])->assertNotFound();
        $this->post(route('customer.bids.accept', [999999, $bid->id]), ['confirmed' => 1])->assertNotFound();
        $this->post('/customer/bidding-posts/no/bids/no/accept', ['confirmed' => 1])->assertNotFound();
        $this->assertDatabaseCount('task_assignments', 0);
    }

    public function test_deadline_does_not_prevent_selection_but_service_date_does(): void
    {
        [$customer, $task, $bid] = $this->fixture();
        $task->forceFill(['bidding_deadline' => now()->subHour(), 'preferred_date' => today()])->save();
        $this->actingAs($customer);
        $this->accept($task, $bid)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('task_assignments', 1);
    }

    public function test_repeated_and_competing_requests_keep_the_original_winner(): void
    {
        [$customer, $task, $bid, $other] = $this->fixture();
        $this->actingAs($customer);
        $this->accept($task, $bid)->assertSessionHasNoErrors();
        $this->accept($task, $other)->assertSessionHasErrors('bid');
        $this->accept($task, $bid)->assertSessionHasErrors('bid');
        $this->assertDatabaseCount('task_assignments', 1);
        $this->assertSame($bid->id, TaskAssignment::sole()->accepted_bid_id);
    }

    public function test_provider_interfaces_show_accepted_and_not_selected_and_reject_withdrawal_and_new_bids(): void
    {
        [$customer, $task, $bid, $other] = $this->fixture();
        app(BidAcceptanceService::class)->accept($customer, $task->id, $bid->id);
        $this->actingAs($bid->provider)->get(route('provider.bids.index'))->assertOk()->assertSee('Accepted');
        $this->get(route('provider.dashboard'))->assertOk()->assertSee('Accepted')->assertSee('Accepted selections');
        $this->get(route('provider.bids.show', $bid->id))->assertOk()->assertSee('Your bid was accepted')->assertDontSee('Withdraw Bid');
        $this->patch(route('provider.bids.withdraw', $bid->id))->assertSessionHasErrors('bid');
        $this->actingAs($other->provider)->get(route('provider.bids.index'))->assertOk()->assertSee('Not Selected');
        $this->actingAs(User::factory()->create(['account_type' => 'provider']))->post(route('provider.bids.store', $task->id), ['commission_policy_id' => PlatformCommissionSetting::latest('id')->value('id'), 'amount' => 800, 'message' => 'I can do this task with my own tools and experience.'])->assertSessionHasErrors('task');
        $this->assertDatabaseCount('bids', 2);
        $this->assertSame('submitted', $bid->fresh()->status);
    }

    public function test_selected_task_cannot_be_edited_cancelled_closed_or_reopened_even_if_status_is_corrupted(): void
    {
        [$customer, $task, $bid] = $this->fixture();
        app(BidAcceptanceService::class)->accept($customer, $task->id, $bid->id);
        $task->forceFill(['status' => 'open'])->save();
        $this->assertFalse($task->fresh()->canReceiveBids());
        $this->assertFalse($task->fresh()->canEdit());
        $this->actingAs($customer);
        foreach (['cancelled', 'closed', 'reopen'] as $action) {
            $this->post(route('bidding-posts.store'), ['action' => $action, 'post_id' => $task->id])->assertSessionHasErrors('post_id');
        }
        $this->assertDatabaseCount('task_assignments', 1);
    }

    public function test_confirmation_post_method_and_csrf_are_required(): void
    {
        [$customer, $task, $bid] = $this->fixture();
        $this->actingAs($customer);
        $this->accept($task, $bid, [])->assertSessionHasErrors('confirmed');
        $this->get(route('customer.bids.accept', [$task->id, $bid->id]))->assertStatus(405);
        $this->app->instance('env', 'local');
        $this->accept($task, $bid)->assertStatus(419);
        $this->assertDatabaseCount('task_assignments', 0);
    }

    public function test_sorting_is_server_side_and_provider_private_fields_are_hidden(): void
    {
        [$customer, $task, $bid, $other] = $this->fixture();
        $bid->update(['message' => '<script>alert("x")</script> A detailed proposal with malicious input.']);
        $this->actingAs($customer)->get(route('customer.bids.index', [$task->id, 'sort' => 'lowest']))->assertOk()
            ->assertViewHas('bids', fn ($bids) => $bids->first()->id === $bid->id)
            ->assertDontSee($bid->provider->email)->assertDontSee($bid->provider->phone)->assertDontSee('<script>alert', false)->assertSee('&lt;script&gt;', false);
        $this->get(route('customer.bids.index', [$task->id, 'sort' => 'highest']))->assertViewHas('bids', fn ($bids) => $bids->first()->id === $other->id);
        $this->get(route('customer.bids.index', [$task->id, 'sort' => 'bad']))->assertSessionHasErrors('sort');
    }

    public function test_database_uniqueness_protects_one_selection_per_task(): void
    {
        [$customer, $task, $bid, $other] = $this->fixture();
        app(BidAcceptanceService::class)->accept($customer, $task->id, $bid->id);
        $this->expectException(QueryException::class);
        TaskAssignment::create(['post_id' => $task->id, 'accepted_bid_id' => $other->id, 'provider_id' => $other->provider_id, 'selected_at' => now()]);
    }

    public function test_composite_foreign_key_rejects_a_bid_from_another_task(): void
    {
        [, $task] = $this->fixture();
        [, , $bid] = $this->fixture();
        $this->expectException(QueryException::class);
        TaskAssignment::create(['post_id' => $task->id, 'accepted_bid_id' => $bid->id, 'provider_id' => $bid->provider_id, 'selected_at' => now()]);
    }

    public function test_composite_foreign_key_rejects_the_wrong_provider(): void
    {
        [, $task, $bid, $other] = $this->fixture();
        $this->expectException(QueryException::class);
        TaskAssignment::create(['post_id' => $task->id, 'accepted_bid_id' => $bid->id, 'provider_id' => $other->provider_id, 'selected_at' => now()]);
    }

    public function test_failure_after_selection_insert_rolls_back_every_write(): void
    {
        [$customer, $task, $bid] = $this->fixture();
        DB::statement("CREATE TRIGGER reject_close BEFORE UPDATE ON bidding_posts BEGIN SELECT RAISE(ABORT, 'test failure'); END");
        try {
            app(BidAcceptanceService::class)->accept($customer, $task->id, $bid->id);
            $this->fail('Expected database failure');
        } catch (QueryException|ValidationException) {
            $this->assertDatabaseCount('task_assignments', 0);
            $this->assertSame('open', $task->fresh()->status);
        }
    }
}
