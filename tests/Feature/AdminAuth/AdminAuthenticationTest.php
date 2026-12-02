<?php

namespace Tests\Feature\AdminAuth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AdminAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_login_renders_protected_form_without_registration_or_credentials(): void
    {
        $this->get(route('admin.login'))->assertOk()->assertViewIs('features.admin-auth.login')
            ->assertSee('Administration Portal')->assertSee('admin-auth.css')->assertSee('admin-auth.js')
            ->assertSee('name="_token"', false)->assertSee('autocomplete="current-password"', false)
            ->assertSee('data-password-toggle="admin-password"', false)->assertDontSee('Sign Up')->assertDontSee('name="account_type"', false);
    }

    public function test_admin_authenticates_with_normalized_email_and_rotated_session(): void
    {
        $password = Str::password(24);
        $admin = User::factory()->create(['email' => 'operator@example.test', 'account_type' => 'admin', 'password' => $password]);
        $this->get(route('admin.login'));
        $session = app('session.store');
        $oldId = $session->getId();
        $oldToken = $session->token();
        $this->post(route('admin.login.submit'), ['email' => ' OPERATOR@example.test ', 'password' => $password, 'account_type' => 'customer'])
            ->assertRedirect(route('admin.home'))->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($admin);
        $this->assertNotSame($oldId, $session->getId());
        $this->assertNotSame($oldToken, $session->token());
        $this->get(route('admin.home'))->assertOk()->assertSee($admin->name)->assertSee('Full platform management arrives in F8.')
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    #[DataProvider('rejectedAccounts')]
    public function test_invalid_admin_credentials_and_wrong_roles_return_the_same_generic_error(string $role, bool $wrongPassword): void
    {
        $password = Str::password(24);
        $user = User::factory()->create(['account_type' => $role, 'password' => $password]);
        $email = $role === 'admin' && ! $wrongPassword ? 'unknown@example.test' : $user->email;
        $attempt = $wrongPassword ? Str::password(24) : $password;
        $this->from(route('admin.login'))->post(route('admin.login.submit'), ['email' => $email, 'password' => $attempt, 'account_type' => 'admin'])
            ->assertRedirect(route('admin.login'))->assertSessionHasErrors(['email' => 'Invalid email or password.'])
            ->assertSessionHasInput('email', $email)->assertSessionMissing('_old_input.password');
        $this->assertGuest();
        $this->get(route('admin.login'))->assertOk()->assertDontSee($attempt)->assertDontSee($password);
    }

    public static function rejectedAccounts(): array
    {
        return [['admin', true], ['admin', false], ['customer', false], ['provider', false]];
    }

    public function test_admin_login_validation_handles_array_input_without_exposing_passwords(): void
    {
        $this->from(route('admin.login'))->post(route('admin.login.submit'), ['email' => ['bad'], 'password' => ['bad']])->assertSessionHasErrors(['email', 'password']);
        $this->get(route('admin.login'))->assertOk();
        $this->assertGuest();
    }

    public function test_login_rejects_passwords_with_null_bytes_or_beyond_bcrypt_limit(): void
    {
        foreach ([str_repeat('x', 73), "invalid\0password"] as $password) {
            $this->post(route('admin.login.submit'), ['email' => 'operator@example.test', 'password' => $password])->assertSessionHasErrors('password')->assertSessionMissing('_old_input.password');
            $this->assertGuest();
        }
    }

    public function test_admin_login_is_rate_limited_even_with_correct_credentials_after_limit(): void
    {
        $password = Str::password(24);
        $admin = User::factory()->create(['account_type' => 'admin', 'password' => $password]);
        for ($i = 0; $i < 6; $i++) {
            $this->post(route('admin.login.submit'), ['email' => $admin->email, 'password' => Str::password(24)])->assertSessionHasErrors('email');
        }
        $this->post(route('admin.login.submit'), ['email' => $admin->email, 'password' => $password])->assertStatus(429)->assertHeader('Retry-After');
        $this->assertGuest();
    }

    #[DataProvider('roles')]
    public function test_standard_login_redirects_all_roles_and_rejects_wrong_role_or_external_intended_urls(string $role, string $destination): void
    {
        $password = Str::password(24);
        $user = User::factory()->create(['account_type' => $role, 'password' => $password]);
        foreach ([route('login'), route('home'), route('admin.login'), 'https://example.org/admin', '//example.org/admin', url('/missing'), ['invalid'], url('/customer/dashboard/../../admin')] as $intended) {
            $this->withSession(['url.intended' => $intended])->post(route('login.store'), ['email' => $user->email, 'password' => $password])->assertRedirect(route($destination));
            $this->assertAuthenticatedAs($user);
            $this->post(route('logout'));
            $this->travel(61)->seconds();
        }
    }

    public static function roles(): array
    {
        return [['customer', 'dashboard'], ['provider', 'provider.dashboard'], ['admin', 'admin.home']];
    }

    public function test_role_appropriate_intended_urls_are_preserved_and_cross_role_destinations_are_discarded(): void
    {
        foreach (['admin' => ['admin.dashboard', 'dashboard'], 'customer' => ['profile.edit', 'admin.home'], 'provider' => ['provider.bids.index', 'admin.home']] as $role => [$allowed, $denied]) {
            $password = Str::password(24);
            $user = User::factory()->create(['account_type' => $role, 'password' => $password]);
            $route = $role === 'admin' ? 'admin.login.submit' : 'login.store';
            $this->withSession(['url.intended' => route($allowed)])->post(route($route), ['email' => $user->email, 'password' => $password])->assertRedirect(route($allowed));
            $this->post(route('logout'));
            $this->withSession(['url.intended' => route($denied)])->post(route($route), ['email' => $user->email, 'password' => $password])->assertRedirect(route($role === 'admin' ? 'admin.home' : ($role === 'provider' ? 'provider.dashboard' : 'dashboard')));
            $this->post(route('logout'));
        }
    }

    public function test_admin_login_and_logout_require_csrf_and_logout_invalidates_session(): void
    {
        $this->app->instance('env', 'local');
        $this->post(route('admin.login.submit'), ['email' => 'unknown@example.test', 'password' => Str::password(24)])->assertStatus(419);
        $admin = User::factory()->create(['account_type' => 'admin', 'password' => Str::password(24)]);
        $this->actingAs($admin)->post(route('logout'))->assertStatus(419);
        $this->app->instance('env', 'testing');
        $this->withSession(['private_marker' => 'private']);
        $session = app('session.store');
        $oldId = $session->getId();
        $oldToken = $session->token();
        $this->get(route('logout'))->assertStatus(405);
        $this->post(route('logout'))->assertRedirect(route('admin.login'))->assertSessionMissing('private_marker');
        $this->assertGuest();
        $this->assertNotSame($oldId, $session->getId());
        $this->assertNotSame($oldToken, $session->token());
        $this->get(route('admin.home'))->assertRedirect(route('admin.login'));
    }
}
