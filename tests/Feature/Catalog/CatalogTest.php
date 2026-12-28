<?php

/*
 * Feature: Catalog / Regression tests.
 * How it works: Uses isolated Laravel requests and assertions to verify this feature's permitted and rejected workflows.
 */

namespace Tests\Feature\Catalog;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_pages_render(): void
    {
        foreach (['/', '/services', '/services/details?service=home-cleaning', '/login', '/register'] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_services_keep_public_styling_for_guests_and_use_workspace_theme_for_customers(): void
    {
        $this->get('/services')->assertOk()
            ->assertDontSee('assets/css/features/dashboard-theme/dashboard-theme.css', false)
            ->assertDontSee('dashboard-workspace', false);

        $customer = User::factory()->create(['account_type' => 'customer']);
        $this->actingAs($customer)->get('/services')->assertOk()
            ->assertSee('assets/css/features/dashboard-theme/dashboard-theme.css', false)
            ->assertSee('dashboard-workspace', false)
            ->assertSee('data-dashboard-menu', false)->assertSee('data-dashboard-backdrop', false);
        $this->get('/services/details?service=home-cleaning')->assertOk()
            ->assertSee('assets/css/features/dashboard-theme/dashboard-theme.css', false)
            ->assertSee('dashboard-workspace', false);
    }

    public function test_catalog_search_filters_and_unknown_service(): void
    {
        $this->get('/services?q=plumbing')->assertOk()->assertSee('Professional Plumbing')->assertDontSee('Deep Home Cleaning');
        $this->get('/services?category=cleaning&price=under-1000&sort=price-low')
            ->assertOk()->assertSee('Bathroom Cleaning')->assertDontSee('Deep Home Cleaning');
        $this->get('/services/details?service=missing')->assertNotFound();
        $this->get('/services/details?service[]=invalid')->assertSessionHasErrors('service');
    }

    public function test_old_php_bookmarks_redirect_with_query_parameters(): void
    {
        $this->get('/customer/service-details.php?service=plumbing')
            ->assertRedirect(route('services.show', ['service' => 'plumbing']))->assertStatus(301);
        $this->get('/customer/profile.php')->assertRedirect(route('profile.edit'))->assertStatus(301);
    }

    public function test_car_services_can_be_found_filtered_and_viewed(): void
    {
        $this->get('/services?q=car')->assertOk()
            ->assertSee('Car Wash &amp; Detailing', false)
            ->assertSee('Car Repair &amp; Maintenance', false)
            ->assertSee('Car Painting &amp; Touch-ups', false);

        foreach (['car-wash', 'car-repair', 'car-painting'] as $category) {
            $this->get('/services?category='.$category)->assertOk()
                ->assertViewHas('filtered', fn ($services) => count($services) === 1 && $services[0]['id'] === $category);
            $this->get('/services/details?service='.$category)->assertOk()
                ->assertSee('assets/images/'.$category.'.svg', false);
            $this->assertFileExists(public_path('assets/images/'.$category.'.svg'));
        }
    }
}
