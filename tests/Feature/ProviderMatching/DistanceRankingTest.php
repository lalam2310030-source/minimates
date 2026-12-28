<?php

namespace Tests\Feature\ProviderMatching;

use App\Features\ProviderMatching\StraightLineDistance;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DistanceRankingTest extends TestCase
{
    use RefreshDatabase;

    public function test_haversine_known_distances_and_boundaries(): void
    {
        $this->assertEqualsWithDelta(111.195, StraightLineDistance::kilometers(0, 0, 0, 1), .001);
        $this->assertSame(0.0, StraightLineDistance::kilometers(23, 90, 23, 90));
        $this->assertEqualsWithDelta(20015.114, StraightLineDistance::kilometers(0, 0, 0, 180), .001);
        $this->assertEqualsWithDelta(222.39, StraightLineDistance::kilometers(0, 179, 0, -179), .001);
    }

    public function test_nearest_first_after_category_area_and_account_filters_with_missing_locations_last(): void
    {
        $customer = User::factory()->create(['account_type' => 'customer']);
        $far = $this->provider(24, 90);
        $missing = $this->provider(null, null);
        $near = $this->provider(23, 90);
        $suspended = $this->provider(23, 90);
        $suspended->forceFill(['account_status' => 'suspended'])->save();
        $wrongCategory = $this->provider(23, 90, ['cleaning']);
        $wrongArea = $this->provider(23, 90, ['plumbing'], 'Uttara');
        $nonProvider = $this->provider(23, 90);
        $nonProvider->forceFill(['account_type' => 'customer'])->save();
        $this->actingAs($customer)->get($this->url())
            ->assertOk()->assertSeeInOrder([$near->name, $far->name, $missing->name])
            ->assertDontSee($suspended->name)->assertDontSee($wrongCategory->name)
            ->assertDontSee($wrongArea->name)->assertDontSee($nonProvider->name)
            ->assertSee('Approximately 0 km')->assertSee('Approximately 111 km')
            ->assertSee('Area match')->assertSee('Nearest first')
            ->assertViewHas('providers', fn ($rows) => $rows->total() === 3 && $rows->last()->matching_distance === null);
    }

    public function test_location_can_be_omitted_or_cleared_without_distance_or_browser_permission(): void
    {
        $this->provider(23, 90);
        $customer = User::factory()->create(['account_type' => 'customer']);
        $this->actingAs($customer)->get(route('customer.providers.index', ['area' => 'Dhanmondi', 'latitude' => '', 'longitude' => '']))
            ->assertOk()->assertSee('Area match')->assertDontSee('Approximately')
            ->assertDontSee('Nearest first')->assertDontSee('geolocation')
            ->assertViewHas('hasLocation', false);
    }

    public function test_invalid_coordinates_and_incomplete_pairs_are_rejected(): void
    {
        $customer = User::factory()->create(['account_type' => 'customer']);
        $this->actingAs($customer);
        foreach ([['latitude' => 91], ['longitude' => -181], ['latitude' => ['bad']], ['latitude' => 'NaN'], ['longitude' => null], ['area' => null]] as $invalid) {
            $this->get($this->url($invalid))->assertSessionHasErrors();
        }
    }

    public function test_provider_location_is_owner_controlled_coarsened_hidden_and_removable(): void
    {
        $provider = $this->provider(null, null);
        $data = ['name' => $provider->name, 'phone' => '01712345678', 'headline' => 'Experienced plumber',
            'bio' => 'Experienced with household plumbing repairs.', 'categories' => ['plumbing'],
            'service_area' => 'Dhanmondi', 'years_experience' => 5,
            'service_latitude' => 23.746789, 'service_longitude' => 90.376543];
        $this->actingAs($provider)->put(route('provider.profile.update'), $data)->assertSessionHasNoErrors();
        $profile = $provider->fresh()->providerProfile;
        $this->assertEquals(23.75, $profile->service_latitude);
        $this->assertEquals(90.38, $profile->service_longitude);
        $this->assertArrayNotHasKey('service_latitude', $profile->toArray());
        $this->assertArrayNotHasKey('service_longitude', $profile->toArray());
        $this->put(route('provider.profile.update'), [...$data, 'service_latitude' => 91])->assertSessionHasErrors('service_latitude');
        $customer = User::factory()->create(['account_type' => 'customer']);
        $this->actingAs($customer)->put(route('provider.profile.update'), $data)->assertForbidden();
        $this->get($this->url())->assertOk()->assertDontSee('23.75')->assertDontSee('90.38')
            ->assertDontSee($provider->email)->assertHeader('Referrer-Policy', 'no-referrer');
        $this->actingAs($provider)->put(route('provider.profile.update'), [...$data, 'service_latitude' => null, 'service_longitude' => null])->assertSessionHasNoErrors();
        $this->assertNull($provider->fresh()->providerProfile->service_latitude);
    }

    public function test_ranking_is_global_across_pages_and_retains_filters(): void
    {
        for ($i = 13; $i >= 0; $i--) {
            $this->provider(23 + $i / 100, 90);
        }
        $this->actingAs(User::factory()->create(['account_type' => 'customer']))->get($this->url(['page' => 2]))
            ->assertOk()->assertViewHas('providers', fn ($rows) => $rows->total() === 14 && $rows->count() === 2 && $rows->first()->matching_distance > 13)
            ->assertSee('latitude=23', false);
    }

    public function test_coordinate_migration_is_reversible_and_preserves_profiles(): void
    {
        $provider = $this->provider(null, null);
        $migration = require database_path('migrations/2026_12_28_000000_add_provider_service_coordinates.php');
        $migration->down();
        $this->assertDatabaseHas('provider_profiles', ['user_id' => $provider->id]);
        $migration->up();
        $this->assertNull($provider->fresh()->providerProfile->service_latitude);
    }

    private function url(array $overrides = []): string
    {
        return route('customer.providers.index', array_replace(['latitude' => 23, 'longitude' => 90, 'category' => 'plumbing', 'area' => 'Dhanmondi'], $overrides));
    }

    private function provider(?float $latitude, ?float $longitude, array $categories = ['plumbing'], string $area = 'Dhanmondi'): User
    {
        $user = User::factory()->create(['account_type' => 'provider']);
        $profile = $user->providerProfile()->create(['headline' => 'Local plumber', 'bio' => 'Experienced household service professional.', 'categories' => $categories, 'service_area' => $area, 'years_experience' => 5]);
        $profile->forceFill(['service_latitude' => $latitude, 'service_longitude' => $longitude])->save();

        return $user;
    }
}
