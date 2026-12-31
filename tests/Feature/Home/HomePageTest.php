<?php

/*
 * Feature: Home / Regression tests.
 * How it works: Uses isolated Laravel requests and assertions to verify this feature's permitted and rejected workflows.
 */

namespace Tests\Feature\Home;

use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class HomePageTest extends TestCase
{
    public function test_home_renders_the_feature_assets_and_real_service_links(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('assets/css/features/home/home.css', false)
            ->assertDontSee('assets/css/features/dashboard-theme/dashboard-theme.css', false)
            ->assertSee('assets/js/features/home/home.js', false)
            ->assertSee(route('services.show', ['service' => 'car-wash']), false)
            ->assertSee('data-ribbon-path', false)
            ->assertSee('Sample starting price')
            ->assertSee('YOUR HOME.');
    }

    #[DataProvider('accountDestinations')]
    public function test_home_uses_the_existing_destination_for_each_account_role(string $role, string $destination): void
    {
        $this->actingAs(User::factory()->make(['id' => 1, 'account_type' => $role]))
            ->get('/')->assertOk()->assertSee(route($destination), false)
            ->assertSee('Your dashboard')->assertSee('name="_token"', false)
            ->assertDontSee('>Log in<', false);
    }

    public static function accountDestinations(): array
    {
        return [['customer', 'dashboard'], ['provider', 'provider.dashboard'], ['admin', 'admin.home']];
    }

    public function test_home_handles_an_empty_catalog_without_fabricated_listings(): void
    {
        config(['catalog.services' => [], 'catalog.categories' => []]);

        $this->get('/')->assertOk()->assertSee('There are no services to display right now.')
            ->assertDontSee('Sample starting price')->assertDontSee('data-card', false);
    }

    public function test_registration_keeps_old_input_ahead_of_the_provider_cta(): void
    {
        $this->withSession(['_old_input' => ['account_type' => 'customer']])
            ->get('/register?account_type=provider')->assertOk()
            ->assertSee('value="customer" checked', false)
            ->assertDontSee('value="provider" checked', false);
    }
}
