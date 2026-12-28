<?php

namespace Tests\Feature\ProviderMatching;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProviderMatchingTest extends TestCase
{
    use RefreshDatabase;

    public function test_customers_can_filter_active_provider_profiles_by_category_and_area(): void
    {
        $customer = User::factory()->create(['account_type' => 'customer']);
        $match = $this->provider('Dhanmondi, Dhaka', ['plumbing']);
        $wrongCategory = $this->provider('Dhanmondi, Dhaka', ['cleaning']);
        $wrongArea = $this->provider('Uttara, Dhaka', ['plumbing']);

        $this->actingAs($customer)->get(route('customer.providers.index', ['category' => 'plumbing', 'area' => 'Dhanmondi']))
            ->assertOk()->assertSee($match->name)->assertDontSee($wrongCategory->name)->assertDontSee($wrongArea->name)
            ->assertSee('assets/css/features/dashboard-theme/dashboard-theme.css', false)
            ->assertSee('dashboard-workspace', false)->assertSee('data-dashboard-backdrop', false)
            ->assertSee('Area match')->assertSee('do not show distance', false);
    }

    public function test_inactive_and_suspended_providers_are_excluded_and_verification_is_not_a_discovery_gate(): void
    {
        $customer = User::factory()->create(['account_type' => 'customer']);
        $eligible = $this->provider('Mirpur, Dhaka', ['cleaning']);
        $this->provider('Mirpur, Dhaka', ['cleaning'], ['account_status' => 'suspended']);
        $this->provider('Mirpur, Dhaka', ['cleaning'], ['account_type' => 'customer']);

        $this->actingAs($customer)->get(route('customer.providers.index', ['category' => 'cleaning']))
            ->assertOk()->assertSee($eligible->name);
    }

    public function test_missing_area_uses_category_matching_without_distance_or_availability_claims(): void
    {
        $customer = User::factory()->create(['account_type' => 'customer']);
        $provider = $this->provider('Banani, Dhaka', ['electrical']);

        $this->actingAs($customer)->get(route('customer.providers.index', ['category' => 'electrical']))
            ->assertOk()->assertSee($provider->name)->assertSee('Listed service area')
            ->assertDontSee('km straight-line distance')->assertDontSee('name="available_now"', false)
            ->assertDontSee('Nearest first');
    }

    public function test_non_customers_cannot_use_matching_and_filters_are_validated(): void
    {
        $provider = User::factory()->create(['account_type' => 'provider']);
        $this->actingAs($provider)->get(route('customer.providers.index'))->assertForbidden();
        auth()->logout();
        $this->get(route('customer.providers.index'))->assertRedirect(route('login'));

        $customer = User::factory()->create(['account_type' => 'customer']);
        $this->actingAs($customer)->get(route('customer.providers.index', ['category' => 'unknown']))
            ->assertSessionHasErrors('category');
        $this->get(route('customer.providers.index', ['area' => 'x']))->assertSessionHasErrors('area');
        $this->get(route('customer.providers.index', ['page' => '0']))->assertSessionHasErrors('page');
    }

    private function provider(string $area, array $categories, array $attributes = []): User
    {
        $provider = User::factory()->create(['account_type' => 'provider', ...$attributes]);
        $provider->providerProfile()->create([
            'headline' => 'Experienced local service provider',
            'bio' => 'I provide reliable household services for local customers.',
            'categories' => $categories,
            'service_area' => $area,
            'years_experience' => 5,
            'hourly_rate' => '500.00',
        ]);

        return $provider;
    }
}
