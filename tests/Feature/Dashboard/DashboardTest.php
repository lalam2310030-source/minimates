<?php

/*
 * Feature: Dashboard / Regression tests.
 * How it works: Uses isolated Laravel requests and assertions to verify this feature's permitted and rejected workflows.
 */

namespace Tests\Feature\Dashboard;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_totals_and_recent_bookings_belong_only_to_the_customer(): void
    {
        $customer = User::factory()->create();
        $other = User::factory()->create();
        $record = ['provider_name' => 'Sample team', 'booking_date' => now()->format('Y-m-d'), 'amount' => 500, 'status' => 'pending'];
        $customer->bookings()->create($record + ['service_name' => 'My car wash']);
        $other->bookings()->create($record + ['service_name' => 'Private booking']);

        $this->actingAs($customer)->get('/customer/dashboard')->assertOk()
            ->assertSee('My car wash')->assertDontSee('Private booking')
            ->assertViewHas('stats', fn ($stats) => (int) $stats['total'] === 1 && (int) $stats['pending'] === 1)
            ->assertSee('assets/css/features/catalog/catalog.css', false)
            ->assertSee('assets/css/features/dashboard-theme/dashboard-theme.css', false)
            ->assertSee('dashboard-workspace', false)
            ->assertSee('data-dashboard-menu', false)
            ->assertSee('data-dashboard-backdrop', false);
    }
}
