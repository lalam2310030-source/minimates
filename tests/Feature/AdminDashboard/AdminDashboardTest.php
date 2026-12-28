<?php

namespace Tests\Feature\AdminDashboard;

use App\Features\TaskProgress\TaskProgressService;
use App\Models\Bid;
use App\Models\Booking;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\TaskProgress\ProgressFixtures;
use Tests\TestCase;

class AdminDashboardTest extends TestCase
{
    use ProgressFixtures, RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['account_type' => 'admin']);
    }

    public function test_every_admin_route_requires_authentication_and_administrator_role(): void
    {
        $assignment = $this->ready('completed');
        $booking = Booking::create(['customer_id' => $assignment->post->customer_id, 'service_name' => 'Cleaning', 'provider_name' => 'Catalog Provider', 'booking_date' => today(), 'amount' => 500, 'status' => 'pending']);
        $urls = ['/admin', '/admin/dashboard', '/admin/customers', '/admin/providers', '/admin/bookings', '/admin/tasks', '/admin/bids', '/admin/assignments', '/admin/analytics', '/admin/audit',
            '/admin/customers/'.$assignment->post->customer_id, '/admin/providers/'.$assignment->provider_id, '/admin/bookings/'.$booking->id, '/admin/tasks/'.$assignment->post_id, '/admin/assignments/'.$assignment->id];
        foreach ($urls as $url) {
            $this->get($url)->assertRedirect(route('admin.login'));
        }
        foreach (['customer', 'provider'] as $role) {
            $this->actingAs(User::factory()->create(['account_type' => $role]));
            foreach ($urls as $url) {
                $this->get($url)->assertForbidden();
            }
        }
        $this->actingAs($this->admin());
        foreach ($urls as $url) {
            $this->get($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        }
        foreach (app('router')->getRoutes() as $route) {
            if (str_starts_with($route->getName() ?? '', 'admin.') && ! str_starts_with($route->getName(), 'admin.login')) {
                $this->assertContains('admin', $route->gatherMiddleware());
                $this->assertContains('auth', $route->gatherMiddleware());
                $this->assertEmpty(array_diff($route->methods(), ['GET', 'HEAD', 'POST', 'PATCH']));
            }
        }
    }

    public function test_dashboard_counts_real_records_and_completion_is_distinct_from_selection(): void
    {
        $this->ready('completed');
        $selected = $this->ready('selected');
        $customer = $selected->post->customer;
        foreach (['pending', 'completed', 'cancelled'] as $status) {
            $customer->bookings()->create(['service_name' => 'Service', 'provider_name' => 'Display', 'booking_date' => today(), 'amount' => 500, 'status' => $status]);
        }
        $this->actingAs($this->admin())->get('/admin')->assertOk()->assertViewHas('stats', [
            'Total customers' => 2, 'Total providers' => 2, 'Total bookings' => 3, 'Pending bookings' => 1,
            'Total task posts' => 2, 'Open tasks' => 0, 'Submitted bids' => 2, 'Selected / assigned tasks' => 2, 'Completed tasks' => 1, 'Suspended customers' => 0, 'Suspended providers' => 0, 'Pending verifications' => 0, 'Open reports' => 0, 'Hidden tasks' => 0, 'Total disputes' => 0, 'Submitted disputes' => 0, 'Disputes under review' => 0, 'Awaiting dispute responses' => 0, 'Resolved disputes' => 0,
        ])->assertViewHas('activity', fn ($activity) => $activity->contains('label', 'Task completed'));
    }

    public function test_empty_dashboard_and_all_empty_monitoring_pages_render(): void
    {
        $this->actingAs($this->admin());
        $this->get('/admin')->assertViewHas('stats', fn ($stats) => array_sum($stats) === 0)->assertSee('No activity yet')
            ->assertSee('assets/css/features/dashboard-theme/dashboard-theme.css', false)
            ->assertSee('dashboard-workspace', false);
        foreach (['customers', 'providers', 'bookings', 'tasks', 'bids', 'assignments', 'analytics', 'audit'] as $page) {
            $this->get('/admin/'.$page)->assertOk()
                ->assertSee('assets/css/features/dashboard-theme/dashboard-theme.css', false)
                ->assertSee('dashboard-workspace', false);
        }
        $this->get('/admin/analytics')->assertSee('No records available for this chart.');
        $this->get('/admin/audit')->assertSee('No administrative changes recorded.');
    }

    public function test_user_search_pagination_sorting_and_detail_role_boundaries(): void
    {
        $users = User::factory()->count(23)->create(['created_at' => now()->subDay()]);
        $known = User::factory()->create(['name' => 'Known Customer', 'email' => 'known@example.test']);
        $provider = User::factory()->create(['account_type' => 'provider', 'name' => 'Local Provider']);
        $this->actingAs($admin = $this->admin());
        $this->get('/admin/customers?q=Known')->assertOk()->assertSee($known->email)->assertDontSee($users[0]->email)->assertViewHas('users', fn ($page) => $page->total() === 1);
        $this->get('/admin/customers?q=known%40example.test')->assertViewHas('users', fn ($page) => $page->total() === 1);
        $this->get('/admin/providers?q=Local')->assertSee('Local Provider')->assertDontSee($known->email);
        $this->get('/admin/customers?sort=oldest')->assertViewHas('users', fn ($page) => $page->count() === 20 && $page->first()->id === $users[0]->id);
        $this->get('/admin/customers?page=2&sort=oldest')->assertViewHas('users', fn ($page) => $page->count() === 4)->assertSee('sort=oldest', false);
        $this->get('/admin/customers/'.$known->id)->assertSee($known->email)->assertDontSee($known->password)->assertDontSee('remember_token');
        $this->get('/admin/providers/'.$provider->id)->assertSee('Not verified');
        $this->get('/admin/providers/'.$known->id)->assertNotFound();
        $this->get('/admin/customers/'.$provider->id)->assertNotFound();
        $this->get('/admin/customers/'.$admin->id)->assertNotFound();
        $this->get('/admin/customers/999999')->assertNotFound();
    }

    public function test_wildcards_and_injection_are_literal_search_terms(): void
    {
        User::factory()->create(['name' => '100% local_provider']);
        User::factory()->create(['name' => '100X localXprovider']);
        $this->actingAs($this->admin());
        foreach (['%', '_'] as $term) {
            $this->get('/admin/customers?q='.urlencode($term))->assertViewHas('users', fn ($page) => $page->total() === 1);
        }
        $this->get('/admin/customers?q='.urlencode("' OR 1=1 --"))->assertViewHas('users', fn ($page) => $page->total() === 0);
    }

    public function test_invalid_filters_are_rejected_without_query_execution_or_server_errors(): void
    {
        $this->actingAs($this->admin());
        foreach ([['q' => ['array']], ['q' => str_repeat('x', 101)], ['status' => 'invented'], ['sort' => 'DROP TABLE users'], ['from' => 'yesterday'], ['from' => '2026-03-02', 'to' => '2026-03-01'], ['page' => -1], ['category' => 'unknown']] as $filters) {
            $this->getJson('/admin/tasks?'.http_build_query($filters))->assertUnprocessable();
        }
        $this->getJson('/admin/assignments/1?history_page=-1')->assertNotFound();
    }

    public function test_booking_filters_details_and_monitoring_preserve_records_and_request_secrets(): void
    {
        $customer = User::factory()->create(['name' => 'Booking Customer']);
        $booking = $customer->bookings()->create(['service_name' => 'Unique plumbing', 'provider_name' => 'Catalog Provider', 'booking_date' => today(), 'amount' => '1250.50', 'status' => 'pending', 'request_key' => str_repeat('a', 64)]);
        $customer->bookings()->create(['service_name' => 'Cleaning', 'provider_name' => 'Display', 'booking_date' => today(), 'amount' => 500, 'status' => 'completed']);
        $before = $booking->fresh()->getRawOriginal();
        $this->actingAs($this->admin());
        foreach (['status=pending', 'q=Unique', 'q=Booking', 'from='.today()->toDateString().'&to='.today()->toDateString()] as $filters) {
            $this->get('/admin/bookings?'.$filters)->assertOk()->assertSee('Unique plumbing');
        }
        $this->get('/admin/bookings?status=cancelled')->assertSee('No bookings match');
        $this->get('/admin/bookings?to='.today()->toDateString())->assertOk()->assertViewHas('bookings', fn ($page) => $page->total() === 2);
        $this->get('/admin/bookings?to='.today()->subDay()->toDateString())->assertOk()->assertViewHas('bookings', fn ($page) => $page->total() === 0);
        $this->get('/admin/bookings/'.$booking->id)->assertSee('BDT 1,250.50')->assertSee('Catalog Provider')->assertDontSee(str_repeat('a', 64));
        $this->assertSame($before, $booking->fresh()->getRawOriginal());
        $this->assertDatabaseCount('bookings', 2);
        $this->post('/admin/bookings/'.$booking->id, ['status' => 'completed'])->assertStatus(405);
    }

    public function test_task_bid_and_assignment_monitoring_uses_authoritative_selection_without_mutations(): void
    {
        $assignment = $this->ready('completed');
        $post = $assignment->post;
        $before = $assignment->getRawOriginal();
        $this->actingAs($this->admin());
        $this->get('/admin/tasks?category=plumbing&status=closed&q=kitchen')->assertOk()->assertViewHas('posts', fn ($page) => $page->total() === 1);
        $this->get('/admin/tasks?category=cleaning')->assertViewHas('posts', fn ($page) => $page->total() === 0);
        $this->get('/admin/tasks/'.$post->id)->assertSee('Selected offer')->assertSee('BDT 950.25')->assertSee($assignment->provider->name);
        $this->get('/admin/bids?status=submitted&q='.$assignment->accepted_bid_id)->assertViewHas('bids', fn ($page) => $page->total() === 1)->assertSee('Selected offer');
        $this->get('/admin/bids?status=withdrawn')->assertViewHas('bids', fn ($page) => $page->total() === 0);
        $this->get('/admin/assignments?status=completed&q='.urlencode($assignment->provider->name))->assertViewHas('assignments', fn ($page) => $page->total() === 1);
        $this->get('/admin/assignments/'.$assignment->id)->assertSee('Customer confirmed completion')->assertSee($assignment->completed_at->format('d M Y, H:i'))->assertSee('Completion confirmed')->assertSee('The plumbing repair is finished and tested.');
        $this->assertSame($before, $assignment->fresh()->getRawOriginal());
        $this->assertSame('submitted', $assignment->acceptedBid->fresh()->status);
        $this->assertDatabaseCount('task_status_history', 4);
        $this->assertDatabaseCount('admin_audit_logs', 0);
    }

    public function test_corrections_progress_and_independent_history_pagination_are_visible(): void
    {
        $assignment = $this->ready('completion_submitted');
        $service = app(TaskProgressService::class);
        $assignment = $service->perform($assignment->post->customer, $assignment->id, 'requestRevision', 2, 'Please correct the remaining leak in the tap.');
        for ($i = 0; $i < 21; $i++) {
            $assignment = $service->perform($assignment->provider, $assignment->id, 'addProgress', $assignment->progress_version, 'Progress note number '.$i.' for this repair.');
        }
        $this->actingAs($this->admin())->get('/admin/assignments/'.$assignment->id)->assertSee('Please correct the remaining leak')->assertSee('Correction requested')->assertViewHas('updates', fn ($p) => $p->count() === 20)->assertViewHas('history', fn ($p) => $p->count() === 20);
        $this->get('/admin/assignments/'.$assignment->id.'?progress_page=2&history_page=2')->assertOk()->assertSee('Progress note number 20')->assertViewHas('updates', fn ($p) => $p->count() === 1);
    }

    public function test_analytics_aggregates_real_data_with_twelve_month_bounds_and_no_admin_registrations(): void
    {
        $this->travelTo(now()->startOfMonth()->addDays(3));
        $a = $this->ready('completed');
        User::factory()->create(['created_at' => now()->subMonths(14)]);
        $a->post->customer->bookings()->create(['service_name' => 'Cleaning', 'provider_name' => 'Display', 'booking_date' => today(), 'amount' => 500, 'status' => 'pending']);
        Bid::create(['provider_id' => User::factory()->create(['account_type' => 'provider'])->id, 'post_id' => $a->post_id, 'amount' => 100, 'message' => 'Withdrawn offer', 'status' => 'withdrawn']);
        $this->actingAs($this->admin())->get('/admin/analytics')->assertOk()->assertViewHas('charts', function ($charts) {
            $values = array_values($charts);

            return count($values[0]) === 12 && array_sum($values[0]) === 3 && $values[1]['customer'] === 2 && $values[1]['provider'] === 2
                && $values[2]['pending'] === 1 && $values[3]['closed'] === 1 && array_sum($values[4]) === 1 && $values[5]['completed'] === 1;
        });
    }

    public function test_queries_do_not_grow_with_number_of_accounts_and_analytics_do_not_hydrate_records(): void
    {
        $this->actingAs($this->admin());
        $measure = function (string $url): array {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get($url)->assertOk();
            $queries = DB::getQueryLog();
            DB::disableQueryLog();

            return $queries;
        };
        User::factory()->create(['account_type' => 'provider']);
        $before = count($measure('/admin/providers'));
        User::factory()->count(20)->create(['account_type' => 'provider']);
        $this->assertLessThanOrEqual($before + 1, count($measure('/admin/providers')));
        $queries = $measure('/admin/analytics');
        $this->assertLessThanOrEqual(8, count($queries));
        foreach ($queries as $query) {
            $this->assertStringNotContainsString('select *', strtolower($query['query']));
        }
    }

    public function test_untrusted_content_is_escaped_and_audit_is_read_only(): void
    {
        $user = User::factory()->create(['name' => '<script>alert(1)</script>']);
        $this->actingAs($this->admin())->get('/admin/customers/'.$user->id)->assertSee('&lt;script&gt;', false)->assertDontSee('<script>alert', false)->assertDontSee($user->password);
        $this->post('/admin/users/'.$user->id.'/suspend', ['reason' => 'test'])->assertNotFound();
        $this->post('/admin/audit', ['action' => 'fake'])->assertStatus(405);
        $this->assertDatabaseCount('admin_audit_logs', 0);
    }

    public function test_audit_foundation_preserves_records_and_refuses_lossy_rollback(): void
    {
        $admin = $this->admin();
        // Fixture only: F8 exposes no administrative mutation or audit-writing endpoint.
        DB::table('admin_audit_logs')->insert(['admin_id' => $admin->id, 'action' => 'fixture_event', 'target_type' => 'user', 'target_id' => 123, 'created_at' => now(), 'metadata' => json_encode(['private_field' => 'do-not-render'])]);
        $this->actingAs($admin)->get('/admin/audit')->assertOk()->assertSee('fixture_event')->assertSee($admin->name)->assertDontSee('do-not-render');
        $migration = require database_path('migrations/2026_12_03_000000_create_admin_audit_logs_table.php');
        try {
            $migration->down();
            $this->fail('Audit migration discarded populated history.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('Audit records exist', $exception->getMessage());
        }
        $this->assertDatabaseCount('admin_audit_logs', 1);
    }
}
