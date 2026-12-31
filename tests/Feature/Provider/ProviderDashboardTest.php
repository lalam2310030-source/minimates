<?php

namespace Tests\Feature\Provider;

use App\Models\Bid;
use App\Models\BiddingPost;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProviderDashboardTest extends TestCase
{
    use RefreshDatabase;

    private function provider(): User
    {
        return User::factory()->create(['account_type' => 'provider']);
    }

    private function task(array $overrides = []): BiddingPost
    {
        $task = new BiddingPost;
        $task->forceFill(array_replace([
            'customer_id' => User::factory()->create()->id, 'title' => 'Repair kitchen plumbing',
            'category' => 'plumbing', 'description' => 'Repair the leaking kitchen tap and inspect pipes.',
            'location' => 'Dhanmondi, Dhaka', 'budget_min' => 500, 'budget_max' => 1500,
            'preferred_date' => today()->addDays(3), 'bidding_deadline' => now()->addDay(), 'status' => 'open',
        ], $overrides))->save();

        return $task;
    }

    private function bid(User $provider, BiddingPost $task, array $overrides = []): Bid
    {
        return $provider->bids()->create(array_replace([
            'post_id' => $task->id, 'amount' => 900.50, 'message' => 'I can help with this task.', 'status' => 'submitted',
        ], $overrides));
    }

    private function profile(array $overrides = []): array
    {
        return array_replace([
            'name' => 'Expert Provider', 'phone' => '01712345678', 'headline' => 'Professional residential plumber',
            'bio' => 'I have years of experience repairing residential plumbing.', 'categories' => ['plumbing', 'cleaning'],
            'service_area' => 'Dhanmondi, Dhaka', 'years_experience' => 5, 'hourly_rate' => '550.25',
        ], $overrides);
    }

    public function test_every_provider_endpoint_requires_authentication_and_provider_role(): void
    {
        $task = $this->task();
        $urls = ['/provider/dashboard', '/provider/tasks', '/provider/tasks/'.$task->id, '/provider/profile', '/provider/bids'];
        foreach ($urls as $url) {
            $this->get($url)->assertRedirect(route('login'));
        }
        $this->put('/provider/profile', $this->profile())->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create());
        foreach ($urls as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->put('/provider/profile', $this->profile())->assertForbidden();
        $this->assertDatabaseCount('provider_profiles', 0);
    }

    public function test_login_uses_provider_dashboard_and_discards_wrong_role_or_external_intended_urls(): void
    {
        $provider = $this->provider();
        foreach ([route('dashboard'), 'https://example.org/provider/tasks', '//example.org/path'] as $intended) {
            $this->withSession(['url.intended' => $intended])->post('/login', ['email' => $provider->email, 'password' => 'password'])
                ->assertRedirect(route('provider.dashboard'));
            $this->post(route('logout'));
        }
        $this->withSession(['url.intended' => route('provider.tasks.index', ['category' => 'plumbing'])])
            ->post('/login', ['email' => $provider->email, 'password' => 'password'])
            ->assertRedirect(route('provider.tasks.index', ['category' => 'plumbing']));
        $this->post(route('logout'));
        $customer = User::factory()->create();
        $this->withSession(['url.intended' => route('provider.dashboard')])
            ->post('/login', ['email' => $customer->email, 'password' => 'password'])->assertRedirect(route('dashboard'));
    }

    public function test_dashboard_uses_real_counts_and_only_the_current_providers_bids(): void
    {
        $provider = $this->provider();
        $task = $this->task();
        $this->bid($provider, $task);
        $this->bid($provider, $this->task(['status' => 'closed']), ['status' => 'withdrawn']);
        $this->bid($this->provider(), $task, ['message' => 'Private competitor bid']);
        $this->task(['status' => 'cancelled']);
        $this->task(['bidding_deadline' => now()]);
        $this->actingAs($provider)->get('/provider/dashboard')->assertOk()->assertViewHas('stats', [
            'Available tasks' => 1, 'Total bids' => 2, 'Submitted bids' => 1, 'Withdrawn bids' => 1, 'Accepted selections' => 0,
            'Total Assignments' => 0, 'Awaiting Acknowledgement' => 0, 'Acknowledged Assignments' => 0,
            'In Progress' => 0, 'Awaiting Customer Confirmation' => 0, 'Completed Tasks' => 0,
        ])->assertSee('Create profile')->assertDontSee('Private competitor bid');
        $this->get('/provider/dashboard')->assertSee('assets/css/features/dashboard-theme/dashboard-theme.css', false)
            ->assertSee('data-dashboard-menu', false)->assertSee('data-dashboard-backdrop', false);
    }

    public function test_provider_workspace_pages_share_the_theme_and_responsive_shell(): void
    {
        $this->actingAs($this->provider());
        foreach ([
            '/provider/dashboard', '/provider/tasks', '/provider/bids', '/provider/assignments',
            '/provider/profile', '/provider/verification', '/provider/nearby-requests',
            '/provider/commissions', '/provider/earnings', '/provider/payouts',
        ] as $url) {
            $this->get($url)->assertOk()
                ->assertSee('assets/css/features/dashboard-theme/dashboard-theme.css', false)
                ->assertSee('dashboard-workspace', false)
                ->assertSee('data-dashboard-menu', false)
                ->assertSee('data-dashboard-backdrop', false);
        }
    }

    public function test_discovery_excludes_unavailable_posts_and_does_not_expose_contact_information(): void
    {
        $customer = User::factory()->create(['email' => 'private@example.test', 'phone' => '01999999999']);
        $open = $this->task(['customer_id' => $customer->id]);
        foreach ([['status' => 'closed'], ['status' => 'cancelled'], ['bidding_deadline' => now()], ['bidding_deadline' => now()->subMinute()], ['preferred_date' => today()->subDay()], ['customer_id' => $this->provider()->id]] as $attributes) {
            $hidden = $this->task($attributes + ['title' => 'Unavailable private task']);
            $this->actingAs($this->provider())->get('/provider/tasks/'.$hidden->id)->assertNotFound();
        }
        $this->get('/provider/tasks')->assertOk()->assertViewHas('tasks', fn ($tasks) => $tasks->total() === 1)
            ->assertSee($open->title)->assertDontSee('Unavailable private task')->assertDontSee($customer->email)->assertDontSee($customer->phone);
        $this->get('/provider/tasks/'.$open->id)->assertOk()->assertSee($customer->name)->assertDontSee($customer->email)->assertDontSee($customer->phone);
        $this->get('/provider/tasks/999999')->assertNotFound();
    }

    public function test_filters_combine_search_category_location_and_overlapping_budget_and_sort(): void
    {
        $this->actingAs($this->provider());
        $match = $this->task();
        $other = $this->task(['title' => 'Clean a house', 'category' => 'cleaning', 'location' => 'Uttara', 'budget_min' => 3000, 'budget_max' => 5000]);
        $this->get('/provider/tasks?'.http_build_query(['q' => 'leaking', 'category' => 'plumbing', 'location' => 'Dhanmondi', 'budget_min' => 1000, 'budget_max' => 2000]))
            ->assertOk()->assertViewHas('tasks', fn ($tasks) => $tasks->total() === 1 && $tasks->first()->id === $match->id);
        $this->get('/provider/tasks?budget_max=600')->assertOk()->assertViewHas('tasks', fn ($tasks) => $tasks->total() === 1);
        $this->get('/provider/tasks?sort=budget_high')->assertViewHas('tasks', fn ($tasks) => $tasks->first()->id === $other->id);
        $this->get('/provider/tasks?sort=budget_low')->assertViewHas('tasks', fn ($tasks) => $tasks->first()->id === $match->id);
        $this->get('/provider/tasks?sort=deadline')->assertOk();
        $this->get('/provider/tasks?q='.urlencode("%' OR 1=1 --"))->assertOk()->assertSee('No tasks found.');
        $this->get('/provider/tasks?q=%25')->assertOk()->assertSee('No tasks found.');
        $this->get('/provider/tasks?q=_')->assertOk()->assertSee('No tasks found.');
    }

    public function test_invalid_filters_are_rejected(): void
    {
        $this->actingAs($this->provider());
        foreach ([['q' => ['array']], ['category' => 'invalid'], ['location' => ['array']], ['budget_min' => -1], ['budget_max' => 'invalid'], ['budget_min' => 100, 'budget_max' => 50], ['sort' => 'id desc;'], ['page' => 0]] as $filters) {
            $this->getJson('/provider/tasks?'.http_build_query($filters))->assertUnprocessable();
        }
        $this->getJson('/provider/bids?status=accepted')->assertUnprocessable();
    }

    public function test_task_pagination_preserves_filters_and_uses_a_stable_order(): void
    {
        for ($i = 1; $i <= 14; $i++) {
            $this->task(['title' => 'Plumbing task '.$i]);
        }
        $this->actingAs($this->provider())->get('/provider/tasks?category=plumbing&sort=newest')->assertOk()
            ->assertViewHas('tasks', fn ($tasks) => $tasks->count() === 12 && $tasks->total() === 14)
            ->assertSeeInOrder(['Plumbing task 14', 'Plumbing task 13'])->assertSee('category=plumbing&amp;sort=newest&amp;page=2', false);
        $this->get('/provider/tasks?category=plumbing&page=2')->assertOk()->assertSee('Plumbing task 1')->assertSee('Previous');
    }

    public function test_provider_can_create_and_update_only_their_own_profile_without_changing_identity_role(): void
    {
        $provider = $this->provider();
        $other = $this->provider();
        $this->actingAs($provider)->get('/provider/profile')->assertOk()->assertSee('name="_token"', false);
        $this->put('/provider/profile', $this->profile(['user_id' => $other->id, 'account_type' => 'customer', 'email' => 'changed@example.test', 'verified' => true]))
            ->assertRedirect(route('provider.profile.edit'))->assertSessionHasNoErrors();
        $this->assertSame('provider', $provider->fresh()->account_type);
        $this->assertSame($provider->email, $provider->fresh()->email);
        $this->assertSame(['plumbing', 'cleaning'], $provider->fresh()->providerProfile->categories);
        $this->assertNull($other->fresh()->providerProfile);
        $this->put('/provider/profile', $this->profile(['headline' => 'Updated professional headline', 'hourly_rate' => null]))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('provider_profiles', 1);
        $this->assertDatabaseHas('provider_profiles', ['user_id' => $provider->id, 'headline' => 'Updated professional headline', 'hourly_rate' => null]);
        $this->get('/provider/dashboard')->assertSee('Updated professional headline')->assertSee('Update profile');
    }

    public function test_profile_validation_preserves_saved_data_and_safely_renders_invalid_arrays(): void
    {
        $provider = $this->provider();
        $this->actingAs($provider)->put('/provider/profile', $this->profile())->assertSessionHasNoErrors();
        foreach ([['name' => ['array']], ['phone' => 'invalid'], ['headline' => 'a'], ['bio' => 'short'], ['categories' => []], ['categories' => ['plumbing', 'plumbing']], ['categories' => ['invalid']], ['service_area' => 'a'], ['years_experience' => 81], ['hourly_rate' => -1], ['hourly_rate' => '2.123']] as $invalid) {
            $this->from('/provider/profile')->put('/provider/profile', $this->profile($invalid))->assertRedirect('/provider/profile')->assertSessionHasErrors();
            $this->get('/provider/profile')->assertOk();
        }
        $this->assertSame('Professional residential plumber', $provider->fresh()->providerProfile->headline);
    }

    public function test_history_is_private_filterable_and_paginated_and_keeps_own_unavailable_task_details(): void
    {
        $provider = $this->provider();
        $closed = $this->task(['status' => 'closed']);
        $this->bid($provider, $closed, ['message' => 'My withdrawn history', 'status' => 'withdrawn']);
        for ($i = 0; $i < 13; $i++) {
            $this->bid($provider, $this->task());
        }
        $this->bid($this->provider(), $this->task(['status' => 'cancelled']), ['message' => 'Competitor secret']);
        $this->actingAs($provider)->get('/provider/bids')->assertOk()->assertDontSee('Competitor secret')
            ->assertViewHas('bids', fn ($bids) => $bids->total() === 14 && $bids->count() === 12);
        $this->get('/provider/bids?status=withdrawn')->assertOk()->assertSee('My withdrawn history')
            ->assertViewHas('bids', fn ($bids) => $bids->total() === 1);
        $this->get('/provider/tasks/'.$closed->id)->assertOk()->assertSee('My withdrawn history')->assertSee('No longer available');
        $this->actingAs($this->provider())->get('/provider/tasks/'.$closed->id)->assertNotFound();
        $this->get('/provider/bids')->assertSee('No bids to show.');
    }

    public function test_customer_content_bid_messages_and_profiles_are_escaped(): void
    {
        $provider = $this->provider();
        $task = $this->task(['title' => '<script>alert("task")</script>', 'description' => '<img src=x onerror=alert(1)>']);
        $this->bid($provider, $task, ['message' => '<script>alert("bid")</script>']);
        $this->actingAs($provider)->get('/provider/tasks/'.$task->id)->assertOk()->assertSee('&lt;script&gt;', false)
            ->assertDontSee('<script>alert', false)->assertDontSee('<img src=x', false);
        $this->get('/provider/bids')->assertDontSee('<script>alert', false);
        $this->put('/provider/profile', $this->profile(['headline' => '<script>alert("profile")</script>']))->assertSessionHasNoErrors();
        $this->get('/provider/dashboard')->assertSee('&lt;script&gt;', false)->assertDontSee('<script>alert', false);
    }

    public function test_profile_write_requires_csrf_and_future_bid_actions_do_not_exist(): void
    {
        $this->app->instance('env', 'local');
        $this->actingAs($this->provider())->put('/provider/profile', $this->profile())->assertStatus(419);
        $this->assertDatabaseCount('provider_profiles', 0);
        $this->app->instance('env', 'testing');
        $this->post('/provider/bids', [])->assertStatus(405);
        $this->assertDatabaseCount('bids', 0);
    }

    public function test_profile_migration_refuses_to_drop_saved_profiles(): void
    {
        $this->actingAs($this->provider())->put('/provider/profile', $this->profile())->assertSessionHasNoErrors();
        $migration = require database_path('migrations/2026_11_28_000000_create_provider_profiles_table.php');
        $this->expectException(\RuntimeException::class);
        $migration->down();
    }
}
