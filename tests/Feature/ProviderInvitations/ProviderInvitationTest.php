<?php

namespace Tests\Feature\ProviderInvitations;

use App\Models\BiddingPost;
use App\Models\PlatformCommissionSetting;
use App\Models\ProviderInvitation;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ProviderInvitationTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_invites_matching_provider_and_duplicate_is_rejected_by_service_and_database(): void
    {
        $provider = $this->provider();
        $post = $this->task();
        $this->actingAs($post->customer)->get(route('customer.providers.index', ['post' => $post->id]))
            ->assertOk()->assertSee('Invite to bid');
        $this->post(route('customer.invitations.store'), $this->input($post, $provider))
            ->assertSessionHasNoErrors()->assertSessionHas('status');
        $this->assertDatabaseHas('provider_invitations', ['post_id' => $post->id, 'provider_id' => $provider->id, 'status' => 'pending']);
        $this->get(route('customer.providers.index', ['post' => $post->id]))->assertSee('Invitation: Pending')->assertSee('Cancel invitation');
        $this->post(route('customer.invitations.store'), $this->input($post, $provider))->assertSessionHasErrors('provider_id');
        $this->assertDatabaseCount('provider_invitations', 1);
        try {
            ProviderInvitation::create(['post_id' => $post->id, 'provider_id' => $provider->id, 'status' => 'pending']);
            $this->fail('The database should enforce a unique request/provider pair.');
        } catch (QueryException $exception) {
            $this->assertDatabaseCount('provider_invitations', 1);
        }
    }

    public function test_ownership_roles_and_provider_inbox_are_scoped(): void
    {
        $provider = $this->provider();
        $other = $this->provider();
        $post = $this->task();
        $invitation = ProviderInvitation::create(['post_id' => $post->id, 'provider_id' => $provider->id]);
        $stranger = User::factory()->create();
        $this->actingAs($stranger)->post(route('customer.invitations.store'), $this->input($post, $other))->assertNotFound();
        $this->get(route('customer.providers.index', ['post' => $post->id]))->assertNotFound();
        $this->patch(route('customer.invitations.cancel', $invitation->id))->assertNotFound();
        $this->actingAs($other)->get(route('provider.invitations.index'))->assertOk()->assertDontSee('Service request #'.$post->id);
        $this->patch(route('provider.invitations.accept', $invitation->id))->assertNotFound();
        $this->patch(route('provider.invitations.decline', $invitation->id))->assertNotFound();
        $this->post(route('customer.invitations.store'), $this->input($post, $other))->assertForbidden();
        $this->actingAs(User::factory()->create(['account_type' => 'admin']))->get(route('provider.invitations.index'))->assertForbidden();
        $this->actingAs($post->customer)->get(route('provider.invitations.index'))->assertForbidden();
        $this->actingAs($provider)->get(route('provider.invitations.index'))->assertOk()->assertSee('Service request #'.$post->id);
    }

    public function test_acceptance_reaches_existing_bid_flow_without_assignment_and_normal_selection_still_works(): void
    {
        $provider = $this->provider();
        $post = $this->task();
        $invitation = ProviderInvitation::create(['post_id' => $post->id, 'provider_id' => $provider->id]);
        $this->actingAs($provider)->patch(route('provider.invitations.accept', $invitation->id))
            ->assertRedirect(route('provider.bids.create', $post->id));
        $this->assertSame('accepted', $invitation->fresh()->status);
        $this->assertDatabaseCount('bids', 0);
        $this->assertDatabaseCount('task_assignments', 0);
        $this->get(route('provider.bids.create', $post->id))->assertOk();
        $this->post(route('provider.bids.store', $post->id), [
            'commission_policy_id' => PlatformCommissionSetting::latest('id')->value('id'),
            'amount' => 650, 'message' => 'I can repair the plumbing with suitable tools and care.',
        ])->assertSessionHasNoErrors();
        $bid = $provider->bids()->sole();
        $this->assertSame('submitted', $bid->status);
        $this->assertDatabaseCount('task_assignments', 0);
        $this->actingAs($post->customer)->post(route('customer.bids.accept', [$post->id, $bid->id]), ['confirmed' => 1])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('task_assignments', ['post_id' => $post->id, 'provider_id' => $provider->id]);
    }

    public function test_decline_cancel_and_invalid_transitions_keep_history(): void
    {
        $provider = $this->provider();
        $post = $this->task();
        $invitation = ProviderInvitation::create(['post_id' => $post->id, 'provider_id' => $provider->id]);
        $this->actingAs($provider)->patch(route('provider.invitations.decline', $invitation->id))->assertSessionHasNoErrors();
        $this->assertSame('declined', $invitation->fresh()->status);
        $this->patch(route('provider.invitations.accept', $invitation->id))->assertSessionHasErrors('invitation');
        $this->actingAs($post->customer)->patch(route('customer.invitations.cancel', $invitation->id))->assertSessionHasErrors('invitation');
        $this->post(route('customer.invitations.store'), $this->input($post, $provider))->assertSessionHasErrors('provider_id');
        $second = $this->provider();
        $cancelled = ProviderInvitation::create(['post_id' => $post->id, 'provider_id' => $second->id]);
        $this->patch(route('customer.invitations.cancel', $cancelled->id))->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $cancelled->fresh()->status);
        $this->actingAs($second)->patch(route('provider.invitations.accept', $cancelled->id))->assertSessionHasErrors('invitation');
        $this->assertDatabaseCount('provider_invitations', 2);
    }

    public function test_closed_expired_and_ineligible_accounts_cannot_create_or_respond(): void
    {
        $provider = $this->provider();
        $post = $this->task();
        $invitation = ProviderInvitation::create(['post_id' => $post->id, 'provider_id' => $provider->id]);
        $post->forceFill(['bidding_deadline' => now()->subMinute()])->save();
        $this->actingAs($provider)->get(route('provider.invitations.index'))->assertSee('Status: Expired');
        $this->patch(route('provider.invitations.accept', $invitation->id))->assertSessionHasErrors('invitation');
        $this->actingAs($post->customer)->post(route('customer.invitations.store'), $this->input($post, $this->provider()))->assertSessionHasErrors('post_id');
        $post->forceFill(['bidding_deadline' => now()->addDay(), 'status' => 'closed'])->save();
        $this->post(route('customer.invitations.store'), $this->input($post, $this->provider()))->assertSessionHasErrors('post_id');
        $post->forceFill(['status' => 'open'])->save();
        $wrongCategory = $this->provider('cleaning');
        $wrongArea = $this->provider('plumbing', 'Uttara');
        foreach ([$wrongCategory, $wrongArea] as $bad) {
            $this->post(route('customer.invitations.store'), $this->input($post, $bad))->assertSessionHasErrors('provider_id');
        }
        $suspended = $this->provider();
        $suspended->forceFill(['account_status' => 'suspended'])->save();
        $this->post(route('customer.invitations.store'), $this->input($post, $suspended))->assertSessionHasErrors('provider_id');
        $provider->forceFill(['account_status' => 'suspended'])->save();
        $this->actingAs($provider)->patchJson(route('provider.invitations.accept', $invitation->id))->assertForbidden();
    }

    public function test_provider_inbox_omits_private_contact_address_and_coordinates(): void
    {
        $provider = $this->provider();
        $post = $this->task();
        ProviderInvitation::create(['post_id' => $post->id, 'provider_id' => $provider->id]);
        $this->actingAs($provider)->get(route('provider.invitations.index'))->assertOk()
            ->assertSee('Service request #'.$post->id)
            ->assertDontSee($post->customer->email)->assertDontSee($post->customer->phone)
            ->assertDontSee('Secret house 481')->assertDontSee('Private title')
            ->assertDontSee('private description')->assertDontSee('23.123456')->assertDontSee('90.123456')
            ->assertHeader('Cache-Control', 'no-store, private')->assertHeader('Referrer-Policy', 'no-referrer');
    }

    public function test_ineligible_requests_and_changed_profile_cannot_be_accepted(): void
    {
        $provider = $this->provider();
        $post = $this->task();
        $invitation = ProviderInvitation::create(['post_id' => $post->id, 'provider_id' => $provider->id]);
        $provider->providerProfile->forceFill(['service_area' => 'Uttara'])->save();
        $this->actingAs($provider)->patch(route('provider.invitations.accept', $invitation->id))->assertSessionHasErrors('invitation');
        $provider->providerProfile->forceFill(['service_area' => 'Dhanmondi'])->save();
        $post->forceFill(['moderation_status' => 'hidden'])->save();
        $this->patch(route('provider.invitations.accept', $invitation->id))->assertSessionHasErrors('invitation');
        $this->actingAs($post->customer)->post(route('customer.invitations.store'), $this->input($post, $this->provider()))->assertSessionHasErrors('post_id');
        $post->forceFill(['moderation_status' => 'visible'])->save();
        $other = $this->provider();
        $other->bids()->create(['post_id' => $post->id, 'amount' => 600, 'message' => 'A previously submitted proposal with adequate detail.', 'status' => 'withdrawn']);
        $this->post(route('customer.invitations.store'), $this->input($post, $other))->assertSessionHasErrors('provider_id');
    }

    public function test_migration_reverses_when_empty_and_preserves_history_when_populated(): void
    {
        $migration = require database_path('migrations/2026_12_31_000000_create_provider_invitations_table.php');
        $migration->down();
        $this->assertFalse(Schema::hasTable('provider_invitations'));
        $migration->up();
        $this->assertTrue(Schema::hasTable('provider_invitations'));
        $post = $this->task();
        $invitation = ProviderInvitation::create(['post_id' => $post->id, 'provider_id' => $this->provider()->id]);
        try {
            $migration->down();
            $this->fail('Rollback should preserve recorded invitations.');
        } catch (\RuntimeException $exception) {
            $this->assertDatabaseHas('provider_invitations', ['id' => $invitation->id]);
        }
    }

    private function provider(string $category = 'plumbing', string $area = 'Dhanmondi'): User
    {
        $user = User::factory()->create(['account_type' => 'provider']);
        $user->providerProfile()->create(['headline' => 'Local provider', 'bio' => 'Experienced local provider.',
            'categories' => [$category], 'service_area' => $area, 'years_experience' => 3]);

        return $user;
    }

    private function task(array $overrides = []): BiddingPost
    {
        $post = new BiddingPost;
        $post->forceFill(array_replace(['customer_id' => User::factory()->create()->id,
            'title' => 'Private title', 'description' => 'private description', 'category' => 'plumbing',
            'location' => 'Secret house 481', 'public_service_area' => 'Dhanmondi',
            'service_latitude' => 23.123456, 'service_longitude' => 90.123456,
            'budget_min' => 500, 'budget_max' => 1000, 'preferred_date' => today()->addDays(3),
            'bidding_deadline' => now()->addDay(), 'status' => 'open'], $overrides))->save();

        return $post;
    }

    private function input(BiddingPost $post, User $provider): array
    {
        return ['post_id' => $post->id, 'provider_id' => $provider->id];
    }
}
