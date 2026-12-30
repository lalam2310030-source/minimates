<?php

namespace Tests\Feature\ProviderAvailability;

use App\Models\BiddingPost;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ProviderAvailabilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_provider_creates_and_replaces_own_non_overlapping_weekly_schedule(): void
    {
        $provider = $this->provider();
        $weekday = today()->addDays(3)->dayOfWeekIso;
        $data = $this->schedule($weekday, "09:00-12:00\n13:00-17:00");
        $this->actingAs($provider)->get(route('provider.availability.edit'))->assertOk()->assertSee('Working schedule');
        $this->put(route('provider.availability.update'), $data)->assertSessionHasNoErrors()->assertSessionHas('status');
        $this->assertSame(2, $provider->workIntervals()->count());
        $this->get(route('provider.availability.edit'))->assertSee('09:00-12:00')->assertSee('13:00-17:00');
        $this->put(route('provider.availability.update'), $this->schedule($weekday, '10:00-15:00'))->assertSessionHasNoErrors();
        $this->assertSame(1, $provider->workIntervals()->count());
        $this->assertDatabaseHas('provider_work_intervals', ['provider_id' => $provider->id, 'weekday' => $weekday, 'start_time' => '10:00']);
        $this->put(route('provider.availability.update'), $this->schedule($weekday, ''))->assertSessionHasNoErrors();
        $this->assertSame(0, $provider->workIntervals()->count());
    }

    public function test_schedule_management_is_private_and_role_restricted(): void
    {
        $owner = $this->provider();
        $other = $this->provider();
        $weekday = today()->addDays(3)->dayOfWeekIso;
        $this->actingAs($owner)->put(route('provider.availability.update'), $this->schedule($weekday, '06:00-07:00'))->assertSessionHasNoErrors();
        $this->actingAs($other)->get(route('provider.availability.edit', ['provider_id' => $owner->id]))->assertOk()->assertDontSee('06:00-07:00');
        $this->put(route('provider.availability.update'), $this->schedule($weekday, '18:00-19:00') + ['provider_id' => $owner->id])->assertSessionHasNoErrors();
        $this->assertSame('06:00', substr($owner->workIntervals()->first()->start_time, 0, 5));
        $this->assertSame('18:00', substr($other->workIntervals()->first()->start_time, 0, 5));
        $customer = User::factory()->create(['account_type' => 'customer']);
        $this->actingAs($customer)->get(route('provider.availability.edit'))->assertForbidden();
        $this->put(route('provider.availability.update'), $this->schedule($weekday, '09:00-10:00'))->assertForbidden();
        $this->actingAs(User::factory()->create(['account_type' => 'admin']))->get(route('provider.availability.edit'))->assertForbidden();
        $this->put(route('provider.availability.update'), $this->schedule($weekday, '09:00-10:00'))->assertForbidden();
        $owner->forceFill(['account_status' => 'suspended'])->save();
        $this->actingAs($owner)->putJson(route('provider.availability.update'), $this->schedule($weekday, '09:00-10:00'))->assertForbidden();
    }

    public function test_invalid_weekdays_ranges_overlaps_and_dates_are_rejected_without_replacing_schedule(): void
    {
        $provider = $this->provider();
        $weekday = today()->addDays(3)->dayOfWeekIso;
        $this->actingAs($provider)->put(route('provider.availability.update'), $this->schedule($weekday, '09:00-12:00'))->assertSessionHasNoErrors();
        $invalidWeekday = $this->schedule($weekday, '10:00-11:00');
        $invalidWeekday['weekly'][8] = $invalidWeekday['weekly'][$weekday];
        unset($invalidWeekday['weekly'][$weekday]);
        $this->put(route('provider.availability.update'), $invalidWeekday)->assertSessionHasErrors('weekly');
        foreach (['12:00-09:00', '09:00-09:00', '25:00-26:00', "09:00-12:00\n11:00-15:00"] as $bad) {
            $this->put(route('provider.availability.update'), $this->schedule($weekday, $bad))->assertSessionHasErrors('weekly.'.$weekday);
        }
        $this->put(route('provider.availability.update'), $this->schedule($weekday, '10:00-11:00', "2027-02-30\n2027-02-30"))->assertSessionHasErrors('unavailable_dates');
        $this->put(route('provider.availability.update'), $this->schedule($weekday, '10:00-11:00', '2027-02-30'))->assertSessionHasErrors('unavailable_dates');
        $this->assertSame(1, $provider->workIntervals()->count());
        $this->assertSame('09:00', substr($provider->workIntervals()->first()->start_time, 0, 5));
    }

    public function test_matching_uses_time_window_date_only_and_unavailable_date_override(): void
    {
        $customer = User::factory()->create();
        $date = today()->addDays(3);
        $post = $this->task($customer, $date, '10:00', '11:00');
        $match = $this->provider();
        $conflict = $this->provider();
        $noDay = $this->provider();
        $missing = $this->provider();
        $blocked = $this->provider();
        $weekday = $date->dayOfWeekIso;
        $this->actingAs($match)->put(route('provider.availability.update'), $this->schedule($weekday, "09:00-12:00\n13:00-17:00"))->assertSessionHasNoErrors();
        $this->actingAs($conflict)->put(route('provider.availability.update'), $this->schedule($weekday, '13:00-17:00'))->assertSessionHasNoErrors();
        $this->actingAs($noDay)->put(route('provider.availability.update'), $this->schedule($weekday === 7 ? 1 : $weekday + 1, '09:00-17:00'))->assertSessionHasNoErrors();
        $this->actingAs($blocked)->put(route('provider.availability.update'), $this->schedule($weekday, '09:00-17:00', $date->format('Y-m-d')))->assertSessionHasNoErrors();
        $response = $this->actingAs($customer)->get(route('customer.providers.index', ['post' => $post->id]))->assertOk();
        $response->assertViewHas('scheduleSummaries', fn ($rows) => $rows->get($match->id) === 'Schedule matches'
            && $rows->get($conflict->id) === 'Schedule conflict'
            && $rows->get($noDay->id) === 'No schedule match for this date'
            && $rows->get($missing->id) === 'Availability not provided'
            && $rows->get($blocked->id) === 'Schedule conflict');
        $response->assertSee('Invite to bid')->assertDontSee('13:00-17:00')->assertDontSee($post->location);
        $this->assertDatabaseCount('bids', 0);
        $this->assertDatabaseCount('provider_invitations', 0);
        $this->assertDatabaseCount('task_assignments', 0);
        $post->forceFill(['service_start_time' => null, 'service_end_time' => null])->save();
        $this->get(route('customer.providers.index', ['post' => $post->id]))
            ->assertViewHas('scheduleSummaries', fn ($rows) => $rows->get($match->id) === 'Schedule matches (date only)'
                && $rows->get($conflict->id) === 'Schedule matches (date only)' && $rows->get($blocked->id) === 'Schedule conflict')
            ->assertSee('(date only)');
    }

    public function test_matching_preserves_area_distance_account_filters_and_invitation_action(): void
    {
        $customer = User::factory()->create();
        $post = $this->task($customer, today()->addDays(3), '10:00', '11:00');
        $eligible = $this->provider();
        $wrongArea = $this->provider('Uttara');
        $wrongCategory = $this->provider('Dhanmondi', 'cleaning');
        $suspended = $this->provider();
        $suspended->forceFill(['account_status' => 'suspended'])->save();
        $eligible->providerProfile->forceFill(['service_latitude' => 23, 'service_longitude' => 90])->save();
        $this->actingAs($customer)->get(route('customer.providers.index', ['post' => $post->id, 'category' => 'plumbing', 'area' => 'Dhanmondi', 'latitude' => 23, 'longitude' => 90]))
            ->assertOk()->assertSee($eligible->name)->assertSee('Approximately 0 km straight-line distance')
            ->assertSee('Invite to bid')->assertDontSee($wrongArea->name)->assertDontSee($wrongCategory->name)->assertDontSee($suspended->name);
        $this->post(route('customer.invitations.store'), ['post_id' => $post->id, 'provider_id' => $eligible->id])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('provider_invitations', ['post_id' => $post->id, 'provider_id' => $eligible->id]);
        $this->assertDatabaseCount('bids', 0);
        $this->assertDatabaseCount('task_assignments', 0);
    }

    public function test_optional_customer_window_validates_and_owned_edit_can_clear_it(): void
    {
        $customer = User::factory()->create();
        $this->actingAs($customer);
        $base = $this->postInput();
        foreach ([['service_start_time' => '09:00'], ['service_end_time' => '10:00'], ['service_start_time' => '12:00', 'service_end_time' => '11:00'], ['service_start_time' => '25:00', 'service_end_time' => '26:00']] as $bad) {
            $this->post(route('bidding-posts.store'), [...$base, ...$bad])->assertSessionHasErrors();
        }
        $this->assertDatabaseCount('bidding_posts', 0);
        $this->post(route('bidding-posts.store'), [...$base, 'service_start_time' => '09:00', 'service_end_time' => '12:00'])->assertSessionHasNoErrors();
        $post = $customer->biddingPosts()->sole();
        $this->assertSame('09:00', substr($post->service_start_time, 0, 5));
        $this->get(route('bidding-posts.index', ['edit' => $post->id]))->assertSee('value="09:00"', false);
        $other = User::factory()->create();
        $this->actingAs($other)->post(route('bidding-posts.store'), [...$base, 'post_id' => $post->id])->assertNotFound();
        $this->actingAs($customer)->post(route('bidding-posts.store'), [...$base, 'post_id' => $post->id, 'service_start_time' => '', 'service_end_time' => ''])->assertSessionHasNoErrors();
        $this->assertNull($post->fresh()->service_start_time);
        $this->assertNull($post->fresh()->service_end_time);
        $this->post(route('bidding-posts.store'), $base)->assertSessionHasNoErrors();
        $this->assertNull($customer->biddingPosts()->latest('id')->first()->service_start_time);
    }

    public function test_customer_cannot_view_schedule_summaries_for_another_or_closed_request(): void
    {
        $customer = User::factory()->create();
        $post = $this->task($customer, today()->addDays(3), '10:00', '11:00');
        $provider = $this->provider();
        $this->actingAs($provider)->put(route('provider.availability.update'), $this->schedule($post->preferred_date->dayOfWeekIso, '09:00-12:00'))->assertSessionHasNoErrors();
        $this->actingAs(User::factory()->create())->get(route('customer.providers.index', ['post' => $post->id]))->assertNotFound();
        $post->forceFill(['status' => 'closed'])->save();
        $this->actingAs($customer)->get(route('customer.providers.index', ['post' => $post->id]))
            ->assertOk()->assertDontSee('Schedule matches')->assertViewHas('scheduleSummaries', fn ($rows) => $rows->isEmpty());
    }

    public function test_schedule_migration_reverses_when_empty_and_preserves_populated_schedule(): void
    {
        $migration = require database_path('migrations/2026_12_31_000001_add_provider_schedules.php');
        $migration->down();
        $this->assertFalse(Schema::hasTable('provider_work_intervals'));
        $this->assertFalse(Schema::hasColumn('bidding_posts', 'service_start_time'));
        $migration->up();
        $this->assertTrue(Schema::hasColumn('bidding_posts', 'service_end_time'));
        $provider = $this->provider();
        $provider->workIntervals()->create(['weekday' => 1, 'start_time' => '09:00', 'end_time' => '12:00']);
        try {
            $migration->down();
            $this->fail('Rollback should preserve provider schedule data.');
        } catch (\RuntimeException $exception) {
            $this->assertDatabaseCount('provider_work_intervals', 1);
        }
        try {
            $provider->workIntervals()->create(['weekday' => 1, 'start_time' => '09:00', 'end_time' => '15:00']);
            $this->fail('The database should enforce unique provider/day/start keys.');
        } catch (QueryException $exception) {
            $this->assertDatabaseCount('provider_work_intervals', 1);
        }
        $provider->workIntervals()->delete();
        $post = $this->task(User::factory()->create(), today()->addDays(3), '10:00', '11:00');
        try {
            $migration->down();
            $this->fail('Rollback should preserve customer request time windows.');
        } catch (\RuntimeException $exception) {
            $this->assertDatabaseHas('bidding_posts', ['id' => $post->id]);
            $this->assertTrue(Schema::hasColumn('bidding_posts', 'service_start_time'));
        }
    }

    private function provider(string $area = 'Dhanmondi', string $category = 'plumbing'): User
    {
        $user = User::factory()->create(['account_type' => 'provider']);
        $user->providerProfile()->create(['headline' => 'Local professional', 'bio' => 'Experienced in local household service.',
            'categories' => [$category], 'service_area' => $area, 'years_experience' => 3]);

        return $user;
    }

    private function task(User $customer, $date, ?string $start, ?string $end): BiddingPost
    {
        $post = new BiddingPost;
        $post->forceFill(['customer_id' => $customer->id, 'title' => 'Private request title', 'description' => 'Private description for the task',
            'category' => 'plumbing', 'location' => 'Private exact address', 'public_service_area' => 'Dhanmondi',
            'budget_min' => 500, 'budget_max' => 1000, 'preferred_date' => $date,
            'service_start_time' => $start, 'service_end_time' => $end,
            'bidding_deadline' => now()->addDay(), 'status' => 'open'])->save();

        return $post;
    }

    private function schedule(int $weekday, string $hours, string $dates = ''): array
    {
        $weekly = array_fill_keys(range(1, 7), '');
        $weekly[$weekday] = $hours;

        return ['weekly' => $weekly, 'unavailable_dates' => $dates];
    }

    private function postInput(): array
    {
        return ['action' => 'save', 'title' => 'Fix the kitchen plumbing', 'description' => 'Please repair a leaking kitchen pipe carefully.',
            'category' => 'plumbing', 'location' => 'Private exact address', 'public_service_area' => 'Dhanmondi',
            'budget_min' => 500, 'budget_max' => 1000, 'preferred_date' => today()->addDays(3)->format('Y-m-d'),
            'bidding_deadline' => now()->addDay()->format('Y-m-d\TH:i')];
    }
}
