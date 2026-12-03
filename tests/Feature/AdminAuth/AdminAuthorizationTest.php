<?php

namespace Tests\Feature\AdminAuth;

use App\Http\Middleware\EnsureAdmin;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\TaskAssignment\AssignmentFixtures;
use Tests\TestCase;

class AdminAuthorizationTest extends TestCase
{
    use AssignmentFixtures, RefreshDatabase;

    public function test_guests_are_sent_to_admin_login_and_correct_role_is_required_for_every_admin_route(): void
    {
        foreach (['admin.home', 'admin.dashboard'] as $route) {
            $this->get(route($route))->assertRedirect(route('admin.login'));
        }
        foreach (['customer', 'provider', 'admin'] as $role) {
            $user = User::factory()->create(['account_type' => $role, 'password' => Str::password(24)]);
            $this->actingAs($user);
            foreach (['admin.home', 'admin.dashboard'] as $route) {
                $response = $this->get(route($route, ['account_type' => 'admin', 'role' => 'admin', 'user_id' => 1]));
                if ($role === 'admin') {
                    $response->assertOk()->assertHeader('Cache-Control', 'no-store, private');
                } else {
                    $response->assertForbidden();
                }
            }
            $this->get(route('admin.login'))->assertRedirect(route($role === 'admin' ? 'admin.home' : ($role === 'provider' ? 'provider.dashboard' : 'dashboard')));
        }
    }

    public function test_admin_has_no_customer_provider_or_assignment_policy_bypass(): void
    {
        $a = $this->assignment();
        $admin = User::factory()->create(['account_type' => 'admin', 'password' => Str::password(24)]);
        $this->actingAs($admin);
        foreach (['dashboard', 'profile.edit', 'bookings.index', 'provider.dashboard', 'provider.profile.edit', 'provider.bids.index', 'bidding-posts.index'] as $route) {
            $this->get(route($route))->assertForbidden();
        }
        foreach (['viewAsProvider', 'viewAsCustomer', 'acknowledge', 'start', 'addProgress', 'submitCompletion', 'confirmCompletion', 'requestRevision'] as $ability) {
            $this->assertFalse($admin->can($ability, $a));
        }
        $this->get(route('provider.task-progress.show', $a->id))->assertForbidden();
        $this->get(route('customer.task-progress.show', $a->id))->assertForbidden();
        $this->post('/admin/users/'.$a->provider_id.'/role', ['account_type' => 'admin'])->assertNotFound();
        $this->assertSame('provider', $a->provider->fresh()->account_type);
    }

    #[DataProvider('forbiddenRoles')]
    public function test_public_registration_rejects_all_admin_and_unexpected_role_values(mixed $role): void
    {
        $password = Str::password(24);
        $this->post(route('register.store'), [
            'name' => 'Public Member', 'email' => 'member@example.test', 'phone' => '01712345678',
            'password' => $password, 'password_confirmation' => $password, 'terms' => 'on', 'account_type' => $role,
        ])->assertSessionHasErrors('account_type');
        $this->assertDatabaseCount('users', 0);
    }

    public static function forbiddenRoles(): array
    {
        return [['admin'], ['administrator'], ['superadmin'], ['owner'], ['ADMIN'], ['unexpected'], [['admin']], [null]];
    }

    public function test_customer_and_provider_profile_payloads_cannot_elevate_roles(): void
    {
        $customer = User::factory()->create();
        $this->actingAs($customer)->post(route('profile.update'), [
            'name' => 'Updated Customer', 'email' => $customer->email, 'phone' => '01712345678',
            'account_type' => 'admin', 'role' => 'admin', 'is_admin' => true,
        ])->assertSessionHasNoErrors();
        $this->assertTrue($customer->fresh()->isCustomer());
        $provider = User::factory()->create(['account_type' => 'provider']);
        $this->actingAs($provider)->put(route('provider.profile.update'), [
            'name' => 'Updated Provider', 'phone' => '01712345678', 'headline' => 'Experienced local plumber',
            'bio' => 'I repair household plumbing with professional tools.', 'categories' => ['plumbing'],
            'service_area' => 'Dhaka', 'years_experience' => 3, 'hourly_rate' => '500.00',
            'account_type' => 'admin', 'role' => 'admin', 'is_admin' => true,
        ])->assertSessionHasNoErrors();
        $this->assertTrue($provider->fresh()->isProvider());
        $this->assertDatabaseMissing('users', ['account_type' => 'admin']);
    }

    public function test_dashboard_escapes_administrator_name_and_preserves_csrf_logout(): void
    {
        $admin = User::factory()->create(['name' => '<script>alert(1)</script>', 'account_type' => 'admin', 'password' => Str::password(24)]);
        $this->actingAs($admin)->get(route('admin.home'))->assertOk()->assertSee('&lt;script&gt;', false)->assertDontSee('<script>alert', false)
            ->assertSee('name="_token"', false)->assertSee(route('logout'))->assertDontSee('Suspend account');
    }

    public function test_admin_middleware_is_registered_and_each_admin_entry_route_has_auth_and_admin(): void
    {
        $this->get(route('admin.login'))->assertOk();
        $this->assertSame(EnsureAdmin::class, app('router')->getMiddleware()['admin']);
        foreach (['admin.home', 'admin.dashboard'] as $name) {
            $middleware = app('router')->getRoutes()->getByName($name)->gatherMiddleware();
            $this->assertContains('auth', $middleware);
            $this->assertContains('admin', $middleware);
        }
        $this->assertTrue(config('session.http_only'));
        $this->assertSame('lax', config('session.same_site'));
    }
}
