<?php

namespace Tests\Feature\Provider;

use App\Features\ProviderMatching\StraightLineDistance;
use App\Models\BiddingPost;
use App\Models\PlatformCommissionSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class NearbyRequestsTest extends TestCase
{
    use RefreshDatabase;

    public function test_nearest_order_eligibility_and_public_projection(): void
    {
        $provider = $this->provider();
        $far = $this->task(['service_latitude' => 24, 'service_longitude' => 90]);
        $missing = $this->task();
        $near = $this->task(['service_latitude' => 23.012345, 'service_longitude' => 90.001234]);
        $this->task(['category' => 'cleaning']);
        $this->task(['public_service_area' => 'Uttara']);
        $this->task(['status' => 'cancelled']);
        $this->task(['status' => 'closed']);
        $this->task(['moderation_status' => 'hidden']);
        $this->task(['bidding_deadline' => now()->subMinute()]);
        $this->task(['preferred_date' => today()->subDay()]);
        $this->task(['customer_id' => $provider->id]);
        $suspended = User::factory()->create();
        $suspended->forceFill(['account_status' => 'suspended'])->save();
        $this->task(['customer_id' => $suspended->id]);

        $response = $this->actingAs($provider)->get(route('provider.nearby.index'))->assertOk()
            ->assertSee('Area match')->assertSee('Approximately 1 km')->assertSee('Approximately 111 km')
            ->assertDontSee('23.012345')->assertDontSee('90.001234')->assertDontSee('Secret house 481')
            ->assertDontSee($near->customer->name)->assertDontSee($near->customer->phone)->assertDontSee($near->customer->email)
            ->assertDontSee('private description')->assertDontSee('Private title')
            ->assertHeader('Cache-Control', 'no-store, private');
        $response->assertViewHas('tasks', fn ($tasks) => $tasks->total() === 3
            && array_column($tasks->items(), 'id') === [$near->id, $far->id, $missing->id]
            && array_keys($tasks->first()) === ['id', 'category', 'area', 'budget_min', 'budget_max', 'preferred_date', 'distance']);
        $this->assertArrayNotHasKey('service_latitude', $near->toArray());
    }

    public function test_no_origin_or_request_coordinates_uses_area_fallback_and_no_profile_is_empty(): void
    {
        $provider = $this->provider(null, null);
        $legacy = $this->task(['public_service_area' => null, 'location' => 'Dhanmondi, Secret house 481']);
        $this->task(['public_service_area' => 'Dhanmondi', 'service_latitude' => 23, 'service_longitude' => 90]);
        $this->actingAs($provider)->get(route('provider.nearby.index'))->assertOk()->assertSee('Area match')
            ->assertSee('Configured service area match')->assertDontSee('Secret house 481')->assertDontSee('Approximately ')
            ->assertViewHas('tasks', fn ($rows) => $rows->total() === 2);
        $this->actingAs(User::factory()->create(['account_type' => 'provider']))->get(route('provider.nearby.index'))
            ->assertOk()->assertSee('No eligible nearby requests.');
    }

    public function test_existing_and_withdrawn_bids_are_excluded_and_acceptance_still_creates_one_assignment(): void
    {
        $provider = $this->provider();
        $task = $this->task();
        $this->actingAs($provider)->get(route('provider.nearby.index'))->assertSee(route('provider.bids.create', $task->id), false);
        $input = ['commission_policy_id' => PlatformCommissionSetting::latest('id')->value('id'), 'amount' => '600.00', 'message' => 'I have the tools and experience to repair the plumbing.'];
        $this->get(route('provider.bids.create', $task->id))->assertOk()->assertDontSee('Secret house 481')->assertDontSee('23.012345');
        $this->post(route('provider.bids.store', $task->id), $input)->assertSessionHasNoErrors();
        $bid = $provider->bids()->sole();
        $this->get(route('provider.nearby.index'))->assertViewHas('tasks', fn ($rows) => $rows->total() === 0);
        $this->post(route('provider.bids.store', $task->id), $input)->assertSessionHasErrors('bid');
        $this->assertDatabaseCount('task_assignments', 0);
        $this->actingAs($task->customer)->post(route('customer.bids.accept', [$task->id, $bid->id]), ['confirmed' => 1])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('task_assignments', ['post_id' => $task->id, 'provider_id' => $provider->id]);
        $this->actingAs($provider)->get(route('provider.nearby.index'))->assertViewHas('tasks', fn ($rows) => $rows->total() === 0);
        $task->forceFill(['status' => 'open'])->save();
        $this->get(route('provider.nearby.index'))->assertViewHas('tasks', fn ($rows) => $rows->total() === 0);
        $second = $this->task();
        $provider->bids()->create(['post_id' => $second->id, 'amount' => 600, 'message' => $input['message'], 'status' => 'withdrawn']);
        $this->get(route('provider.nearby.index'))->assertViewHas('tasks', fn ($rows) => $rows->total() === 0);
        $this->assertDatabaseCount('task_assignments', 1);
        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_access_and_suspension_reuse_current_policy_and_verification_is_not_required(): void
    {
        $url = route('provider.nearby.index');
        $this->get($url)->assertRedirect(route('login'));
        foreach (['customer', 'admin'] as $role) {
            $this->actingAs(User::factory()->create(['account_type' => $role]))->get($url)->assertForbidden();
        }
        $provider = $this->provider();
        $this->actingAs($provider)->get($url)->assertOk();
        $provider->forceFill(['account_status' => 'suspended'])->save();
        $this->getJson($url)->assertForbidden();
    }

    public function test_coordinates_are_validated_owned_editable_and_removable(): void
    {
        $customer = User::factory()->create();
        $this->actingAs($customer);
        $base = $this->input();
        foreach ([['service_latitude' => 91], ['service_longitude' => -181], ['service_latitude' => 'NaN'], ['service_latitude' => ['bad']], ['service_longitude' => null], ['public_service_area' => null]] as $invalid) {
            $this->post(route('bidding-posts.store'), array_replace($base, $invalid))->assertSessionHasErrors();
        }
        $this->assertDatabaseCount('bidding_posts', 0);
        $this->post(route('bidding-posts.store'), $base)->assertSessionHasNoErrors();
        $task = $customer->biddingPosts()->sole();
        $this->assertEquals(23.012345, $task->service_latitude);
        $this->get(route('bidding-posts.index', ['edit' => $task->id]))->assertOk()->assertSee('23.012345');
        $partialClear = [...$base, 'post_id' => $task->id, 'service_latitude' => null];
        unset($partialClear['service_longitude']);
        $this->post(route('bidding-posts.store'), $partialClear)->assertSessionHasErrors('service_latitude');
        $this->assertEquals(23.012345, $task->fresh()->service_latitude);
        $this->actingAs(User::factory()->create())->post(route('bidding-posts.store'), [...$base, 'post_id' => $task->id])->assertNotFound();
        $this->actingAs($customer)->post(route('bidding-posts.store'), [...$base, 'post_id' => $task->id, 'service_latitude' => null, 'service_longitude' => null])->assertSessionHasNoErrors();
        $this->assertNull($task->fresh()->service_latitude);
        $this->actingAs($this->provider())->post(route('bidding-posts.store'), $base)->assertForbidden();
    }

    public function test_pagination_filters_and_no_all_request_hydration(): void
    {
        $provider = $this->provider();
        for ($i = 14; $i >= 0; $i--) {
            $this->task(['service_latitude' => 23 + $i / 100, 'service_longitude' => 90]);
        }
        DB::enableQueryLog();
        $this->actingAs($provider)->get(route('provider.nearby.index', ['page' => 2, 'category' => 'plumbing', 'budget_min' => 200, 'q' => 'Private']))
            ->assertOk()->assertViewHas('tasks', fn ($rows) => $rows->total() === 15 && count($rows->items()) === 3 && $rows->first()['distance'] >= 13)
            ->assertSee('category=plumbing', false);
        $queries = collect(DB::getQueryLog())->pluck('query')->join(' ');
        $this->assertStringContainsString('limit 12 offset 12', $queries);
        $this->get(route('provider.nearby.index', ['category' => 'cleaning']))->assertViewHas('tasks', fn ($rows) => $rows->total() === 0);
        $this->get(route('provider.nearby.index', ['location' => '%']))->assertViewHas('tasks', fn ($rows) => $rows->total() === 0);
        $this->get(route('provider.nearby.index', ['sort' => ['bad']]))->assertSessionHasErrors('sort');
    }

    public function test_invalid_stored_coordinates_fall_back_and_cannot_expand_service_area(): void
    {
        $provider = $this->provider();
        $this->task(['service_latitude' => 91, 'service_longitude' => 90]);
        $this->task(['service_latitude' => 23, 'service_longitude' => null]);
        $this->task(['public_service_area' => 'Uttara', 'service_latitude' => 23, 'service_longitude' => 90]);
        $this->actingAs($provider)->get(route('provider.nearby.index'))->assertOk()->assertDontSee('Approximately ')
            ->assertViewHas('tasks', fn ($rows) => $rows->total() === 2);
        $provider->providerProfile->forceFill(['service_latitude' => 91])->save();
        $this->get(route('provider.nearby.index'))->assertOk()->assertDontSee('Approximately ');
    }

    public function test_sql_haversine_expression_agrees_with_existing_helper(): void
    {
        $pdo = DB::connection()->getPdo();
        foreach (['sin', 'cos', 'asin', 'sqrt', 'radians' => 'deg2rad', 'power' => 'pow', 'least' => 'min', 'greatest' => 'max'] as $key => $value) {
            $pdo->sqliteCreateFunction(is_int($key) ? $value : $key, $value);
        }
        foreach ([[0, 0, 0, 1], [23.75, 90.38, 23.78, 90.4], [0, 179, 0, -179], [0, 0, 0, 180]] as [$lat, $lon, $otherLat, $otherLon]) {
            [$sql, $bindings] = StraightLineDistance::sqlExpression($lat, $lon);
            $result = DB::selectOne('SELECT '.$sql.' AS distance FROM (SELECT ? AS service_latitude, ? AS service_longitude) AS point', [...$bindings, $otherLat, $otherLon]);
            $this->assertEqualsWithDelta(StraightLineDistance::kilometers($lat, $lon, $otherLat, $otherLon), $result->distance, .000001);
        }
    }

    public function test_additive_migration_preserves_records_and_reverses_only_new_columns(): void
    {
        $task = $this->task();
        $migration = require database_path('migrations/2026_12_28_000001_add_bidding_post_service_location.php');
        $migration->down();
        $this->assertDatabaseHas('bidding_posts', ['id' => $task->id, 'location' => 'Secret house 481']);
        $migration->up();
        $this->assertNull($task->fresh()->service_latitude);
    }

    private function provider(?float $lat = 23, ?float $lon = 90): User
    {
        $user = User::factory()->create(['account_type' => 'provider']);
        $profile = $user->providerProfile()->create(['headline' => 'Local plumber', 'bio' => 'Experienced local plumbing professional.', 'categories' => ['plumbing'], 'service_area' => 'Dhanmondi', 'years_experience' => 5]);
        $profile->forceFill(['service_latitude' => $lat, 'service_longitude' => $lon])->save();

        return $user;
    }

    private function task(array $overrides = []): BiddingPost
    {
        $task = new BiddingPost;
        $task->forceFill(array_replace(['customer_id' => User::factory()->create()->id, 'title' => 'Private title', 'description' => 'private description with personal details',
            'category' => 'plumbing', 'location' => 'Secret house 481', 'public_service_area' => 'Dhanmondi', 'budget_min' => 500, 'budget_max' => 1000,
            'preferred_date' => today()->addDays(3), 'bidding_deadline' => now()->addDay(), 'status' => 'open'], $overrides))->save();

        return $task;
    }

    private function input(): array
    {
        return ['action' => 'save', 'title' => 'Repair kitchen plumbing', 'description' => 'Please repair the leaking kitchen plumbing.', 'category' => 'plumbing', 'location' => 'Secret house 481',
            'public_service_area' => 'Dhanmondi', 'service_latitude' => 23.012345, 'service_longitude' => 90.001234, 'budget_min' => 500, 'budget_max' => 1000,
            'preferred_date' => today()->addDays(3)->format('Y-m-d'), 'bidding_deadline' => now()->addDay()->format('Y-m-d\TH:i')];
    }
}
