<?php

/* Feature: Booking regressions. Exercise persistence, privacy, retries and catalog/dashboard integration. */

namespace Tests\Feature\Booking;

use App\Models\Booking;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BookingTest extends TestCase
{
    use RefreshDatabase;

    private function input(array $overrides = []): array
    {
        return array_replace([
            'service_catalog_id' => 'home-cleaning',
            'booking_date' => now()->addDay()->toDateString(),
            'service_address' => 'House 12, Road 5, Dhaka',
            'customer_notes' => 'Please use the side entrance.',
            'submission_token' => (string) Str::uuid(),
        ], $overrides);
    }

    private function historicalBooking(User $customer, array $overrides = []): Booking
    {
        return $customer->bookings()->create(array_replace([
            'service_name' => 'Historical service', 'provider_name' => 'Recorded provider',
            'booking_date' => '2025-01-01', 'amount' => '350.25', 'status' => 'completed',
        ], $overrides));
    }

    public function test_guests_are_redirected_and_the_selected_service_survives_login(): void
    {
        $url = route('bookings.create', ['service' => 'car-wash']);
        $this->get($url)->assertRedirect(route('login'));
        $customer = User::factory()->create();
        $this->post(route('login.store'), ['email' => $customer->email, 'password' => 'password'])->assertRedirect($url);
        $this->post(route('logout'));
        $this->post(route('bookings.store'), $this->input())->assertRedirect(route('login'));
        $this->get(route('bookings.index'))->assertRedirect(route('login'));
        $this->get(route('bookings.show', 1))->assertRedirect(route('login'));
        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_providers_cannot_access_any_customer_booking_action(): void
    {
        $this->actingAs(User::factory()->create(['account_type' => 'provider']));
        $this->get(route('bookings.create', ['service' => 'home-cleaning']))->assertForbidden();
        $this->post(route('bookings.store'), $this->input())->assertForbidden();
        $this->get(route('bookings.index'))->assertForbidden();
        $this->get(route('bookings.show', 1))->assertForbidden();
        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_customer_can_follow_catalog_link_to_an_independent_booking_form(): void
    {
        $customer = User::factory()->create();
        $url = route('bookings.create', ['service' => 'car-wash']);
        $this->get(route('services.show', ['service' => 'car-wash']))->assertOk()
            ->assertSee($url)->assertSee('Request Booking')->assertDontSee('Online booking is not implemented');
        $this->actingAs($customer)->get(route('bookings.index'))->assertOk()
            ->assertSee('assets/css/features/dashboard-theme/dashboard-theme.css', false)
            ->assertSee('dashboard-workspace', false);
        $response = $this->actingAs($customer)->get($url);
        $response->assertOk()->assertViewIs('features.booking.create')->assertSee('Car Wash &amp; Detailing', false)
            ->assertSee('assets/css/features/booking/booking.css')->assertSee('assets/js/features/booking/booking.js')
            ->assertSee('assets/css/features/dashboard-theme/dashboard-theme.css', false)
            ->assertSee('class="customer-page dashboard-workspace booking-page"', false)
            ->assertSee('name="_token"', false)->assertSee('form="booking-form"', false)
            ->assertSee($customer->email)->assertSee('Asia/Dhaka')->assertSee('not verified or assigned');
        $this->assertTrue(Str::isUuid($response->viewData('submissionToken')));
    }

    public function test_missing_or_unknown_selected_service_returns_404(): void
    {
        $this->actingAs(User::factory()->create());
        foreach ([[], ['service' => 'missing'], ['service' => ['home-cleaning']]] as $query) {
            $this->get(route('bookings.create', $query))->assertNotFound();
        }
    }

    public function test_valid_request_stores_trusted_snapshots_and_updates_history_and_dashboard(): void
    {
        $customer = User::factory()->create();
        $other = User::factory()->create();
        $service = config('catalog.services.0');
        $this->actingAs($customer)->get(route('dashboard'))->assertViewHas('stats', fn ($stats) => (int) $stats['total'] === 0);
        $input = $this->input([
            'customer_id' => $other->id, 'amount' => '0.01', 'status' => 'completed',
            'provider_name' => 'Forged provider', 'service_name' => 'Forged service',
            'request_key' => str_repeat('a', 64),
            'service_address' => '  House 12, Road 5, Dhaka  ', 'customer_notes' => '  Side entrance.  ',
        ]);
        $response = $this->post(route('bookings.store'), $input);
        $booking = $customer->bookings()->sole();
        $response->assertRedirect(route('bookings.show', $booking))->assertSessionHas('success');
        $this->assertSame('pending', $booking->status);
        $this->assertSame($service['name'], $booking->service_name);
        $this->assertSame($service['provider'], $booking->provider_name);
        $this->assertSame('1500.00', $booking->amount);
        $this->assertSame('home-cleaning', $booking->service_catalog_id);
        $this->assertSame($input['booking_date'], $booking->booking_date->toDateString());
        $this->assertSame('House 12, Road 5, Dhaka', $booking->service_address);
        $this->assertSame('Side entrance.', $booking->customer_notes);
        $this->assertArrayNotHasKey('request_key', $booking->toArray());
        $this->assertDatabaseCount('bookings', 1);
        $this->get(route('bookings.show', $booking))->assertOk()->assertSee('Provider confirmation is not available')
            ->assertSee('BDT 1,500.00')->assertSee(route('bookings.index'))->assertSee(route('dashboard'));
        $this->get(route('bookings.index'))->assertSee($service['name'])->assertSee(route('bookings.show', $booking));
        $this->get(route('dashboard'))->assertOk()->assertSee($service['name'])->assertSee(route('bookings.show', $booking))
            ->assertViewHas('stats', fn ($stats) => (int) $stats['total'] === 1 && (int) $stats['pending'] === 1 && (int) $stats['completed'] === 0);
    }

    public function test_every_current_catalog_entry_can_be_requested(): void
    {
        $this->actingAs(User::factory()->create());
        foreach (config('catalog.services') as $service) {
            $this->post(route('bookings.store'), $this->input(['service_catalog_id' => $service['id']]))->assertRedirect();
            $booking = Booking::latest('id')->firstOrFail();
            $this->assertSame($service['id'], $booking->service_catalog_id);
            $this->assertSame($service['name'], $booking->service_name);
            $this->assertSame($service['provider'], $booking->provider_name);
            $this->assertSame(number_format($service['price'], 2, '.', ''), $booking->amount);
        }
        $this->assertDatabaseCount('bookings', count(config('catalog.services')));
    }

    #[DataProvider('invalidInputs')]
    public function test_invalid_input_is_rejected_without_inserting(array $overrides, string $field): void
    {
        $this->actingAs(User::factory()->create())->post(route('bookings.store'), $this->input($overrides))
            ->assertSessionHasErrors($field);
        $this->assertDatabaseCount('bookings', 0);
    }

    public static function invalidInputs(): array
    {
        return [
            'missing service' => [['service_catalog_id' => null], 'service_catalog_id'],
            'unknown service' => [['service_catalog_id' => 'not-a-service'], 'service_catalog_id'],
            'non-string service' => [['service_catalog_id' => ['home-cleaning']], 'service_catalog_id'],
            'missing date' => [['booking_date' => null], 'booking_date'],
            'invalid date' => [['booking_date' => '2026-02-30'], 'booking_date'],
            'timestamp instead of date' => [['booking_date' => '2026-12-01T10:00:00'], 'booking_date'],
            'past date' => [['booking_date' => '2001-01-01'], 'booking_date'],
            'non-string date' => [['booking_date' => ['2026-12-01']], 'booking_date'],
            'missing address' => [['service_address' => null], 'service_address'],
            'whitespace address' => [['service_address' => '   '], 'service_address'],
            'oversized address' => [['service_address' => str_repeat('a', 256)], 'service_address'],
            'non-string address' => [['service_address' => ['location']], 'service_address'],
            'oversized notes' => [['customer_notes' => str_repeat('a', 2001)], 'customer_notes'],
            'non-string notes' => [['customer_notes' => ['notes']], 'customer_notes'],
            'missing submission token' => [['submission_token' => null], 'submission_token'],
            'invalid submission token' => [['submission_token' => 'invalid'], 'submission_token'],
        ];
    }

    public function test_same_day_policy_uses_application_timezone_across_utc_midnight(): void
    {
        $this->travelTo(Carbon::parse('2026-11-27 00:30:00', 'Asia/Dhaka'));
        $this->actingAs(User::factory()->create())->get(route('bookings.create', ['service' => 'home-cleaning']))
            ->assertSee('min="2026-11-27"', false);
        $this->post(route('bookings.store'), $this->input(['booking_date' => '2026-11-26']))->assertSessionHasErrors('booking_date');
        $this->post(route('bookings.store'), $this->input(['booking_date' => '2026-11-27', 'customer_notes' => null]))->assertRedirect();
        $this->assertDatabaseCount('bookings', 1);
        $this->assertNull(Booking::sole()->customer_notes);
    }

    public function test_errors_preserve_safe_form_input_and_submission_token(): void
    {
        $this->actingAs(User::factory()->create());
        $url = route('bookings.create', ['service' => 'home-cleaning']);
        $input = $this->input(['booking_date' => null]);
        $this->from($url)->post(route('bookings.store'), $input)->assertRedirect($url)
            ->assertSessionHasInput('service_address', $input['service_address'])
            ->assertSessionHasInput('submission_token', $input['submission_token']);
        $this->get($url)->assertOk()->assertSee($input['service_address'])
            ->assertSee($input['customer_notes'])->assertSee($input['submission_token']);
    }

    public function test_invalid_array_inputs_can_be_rendered_again_without_a_server_error(): void
    {
        $this->actingAs(User::factory()->create());
        $url = route('bookings.create', ['service' => 'home-cleaning']);
        $this->from($url)->post(route('bookings.store'), $this->input([
            'service_address' => [], 'customer_notes' => [], 'booking_date' => [], 'submission_token' => [],
        ]))->assertRedirect($url)->assertSessionHasErrors();
        $this->get($url)->assertOk();
    }

    public function test_replaying_one_form_returns_the_same_record_without_changing_it(): void
    {
        $customer = User::factory()->create();
        $input = $this->input();
        $this->actingAs($customer)->post(route('bookings.store'), $input)->assertRedirect();
        $booking = Booking::sole();
        $this->post(route('bookings.store'), array_replace($input, ['service_address' => 'Changed address']))
            ->assertRedirect(route('bookings.show', $booking))->assertSessionHas('success', 'This request has already been recorded.');
        $this->assertDatabaseCount('bookings', 1);
        $this->assertSame($input['service_address'], $booking->fresh()->service_address);
        $this->post(route('bookings.store'), $this->input())->assertRedirect();
        $this->assertDatabaseCount('bookings', 2);
    }

    public function test_submission_tokens_are_scoped_to_the_authenticated_customer(): void
    {
        $input = $this->input();
        $first = User::factory()->create();
        $second = User::factory()->create();
        $this->actingAs($first)->post(route('bookings.store'), $input)->assertRedirect();
        $this->actingAs($second)->post(route('bookings.store'), $input)->assertRedirect();
        $this->assertCount(1, $first->bookings);
        $this->assertCount(1, $second->bookings);
        $this->assertDatabaseCount('bookings', 2);
    }

    public function test_customer_can_only_view_their_own_bookings(): void
    {
        $customer = User::factory()->create();
        $mine = $this->historicalBooking($customer, ['service_name' => 'My historical service']);
        $other = $this->historicalBooking(User::factory()->create(), ['service_name' => 'Private other service']);
        $this->actingAs($customer)->get(route('bookings.index'))->assertOk()->assertSee('My historical service')->assertDontSee('Private other service');
        $this->get(route('bookings.show', $mine))->assertOk()->assertSee('My historical service');
        $this->get(route('bookings.show', $other))->assertNotFound()->assertDontSee('Private other service');
        $this->get(route('bookings.show', 999999))->assertNotFound();
    }

    public function test_history_is_paginated_newest_first_and_has_an_empty_state(): void
    {
        $customer = User::factory()->create();
        $this->actingAs($customer)->get(route('bookings.index'))->assertSee("You haven't requested any services yet.", false)
            ->assertSee('Explore Services');
        for ($i = 1; $i <= 12; $i++) {
            $this->historicalBooking($customer, ['service_name' => 'History '.$i]);
        }
        $this->historicalBooking(User::factory()->create(), ['service_name' => 'Other private history']);
        $this->get(route('bookings.index'))->assertOk()->assertViewHas('bookings', fn ($items) => $items->total() === 12 && $items->count() === 10)
            ->assertSeeInOrder(['History 12', 'History 11', 'History 3'])->assertDontSee('History 1<', false)
            ->assertDontSee('Other private history')->assertSee('Next');
        $this->get(route('bookings.index', ['page' => 2]))->assertOk()->assertSeeInOrder(['History 2', 'History 1'])->assertSee('Previous');
    }

    public function test_legacy_records_still_render_without_new_request_fields(): void
    {
        $customer = User::factory()->create();
        $booking = $this->historicalBooking($customer);
        $this->actingAs($customer)->get(route('bookings.show', $booking))->assertOk()->assertSee('Historical service')
            ->assertSee('Recorded provider')->assertSee('BDT 350.25')->assertSee('Not recorded for this historical booking.')
            ->assertSee('Completed');
        $this->assertNull($booking->service_catalog_id);
        $this->assertNull($booking->request_key);
        $this->historicalBooking($customer, ['status' => 'cancelled']);
        $this->get(route('bookings.index'))->assertSee('booking-status-completed')->assertSee('booking-status-cancelled');
    }

    public function test_historical_snapshots_do_not_change_with_the_catalog(): void
    {
        $this->actingAs(User::factory()->create())->post(route('bookings.store'), $this->input())->assertRedirect();
        $booking = Booking::sole();
        config(['catalog.services' => []]);
        $this->get(route('bookings.show', $booking))->assertOk()->assertSee($booking->service_name)->assertSee('BDT 1,500.00');
        $this->get(route('bookings.index'))->assertOk()->assertSee($booking->service_name);
    }

    public function test_customer_instructions_are_escaped(): void
    {
        $this->actingAs(User::factory()->create())->post(route('bookings.store'), $this->input([
            'customer_notes' => '<script>alert("notes")</script>',
            'service_address' => '<img src=x onerror=alert("address")>',
        ]))->assertRedirect();
        $this->get(route('bookings.show', Booking::sole()))->assertOk()->assertSee('&lt;script&gt;', false)
            ->assertSee('&lt;img', false)->assertDontSee('<script>alert', false)->assertDontSee('<img src=x', false);
    }

    public function test_browser_submission_requires_a_csrf_token(): void
    {
        // Laravel normally bypasses CSRF under tests; enable the real middleware path for this request.
        $this->app->instance('env', 'local');
        $this->actingAs(User::factory()->create())->post(route('bookings.store'), $this->input())->assertStatus(419);
        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_rollback_refuses_to_discard_saved_request_details(): void
    {
        $this->actingAs(User::factory()->create())->post(route('bookings.store'), $this->input())->assertRedirect();
        $migration = require database_path('migrations/2026_11_27_000000_add_request_details_to_bookings.php');
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Booking request details exist.');
        $migration->down();
    }
}
