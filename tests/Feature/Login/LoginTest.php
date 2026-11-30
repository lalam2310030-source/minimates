<?php

namespace Tests\Feature\Login;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_open_accessible_login_form(): void
    {
        $this->get(route('login'))->assertOk()->assertViewIs('features.login.index')
            ->assertSee('Welcome Back')->assertSee('name="_token"', false)
            ->assertSee('name="remember"', false)->assertSee('data-password-toggle="login-password"', false)
            ->assertSee('features/login/login.css')->assertSee('features/login/login.js')
            ->assertDontSee('id="register-name"', false);
    }

    public static function roles(): array
    {
        return [['customer', 'dashboard'], ['provider', 'provider.dashboard'], ['admin', 'admin.dashboard']];
    }

    #[DataProvider('roles')]
    public function test_login_uses_stored_role_and_rotates_session(string $role, string $destination): void
    {
        $user = User::factory()->create(['email' => 'member@example.test', 'account_type' => $role]);
        $this->get(route('login'));
        $sessionId = session()->getId();
        $this->post(route('login.store'), ['email' => '  MEMBER@example.test  ', 'password' => 'password', 'account_type' => 'admin'])
            ->assertRedirect(route($destination))->assertSessionHas('status', 'You are now logged in.');
        $this->assertAuthenticatedAs($user);
        $this->assertNotSame($sessionId, session()->getId());
        $this->get(route($destination))->assertOk()->assertSee($user->name);
        $this->assertSame($role, $user->fresh()->account_type);
        $this->get(route('login'))->assertRedirect(route($destination));
        $this->get(route('register'))->assertRedirect(route($destination));
        $this->post(route('register.store'), [])->assertRedirect(route($destination));
    }

    public static function invalidInput(): array
    {
        return [
            'wrong password' => [['email' => 'member@example.test', 'password' => 'incorrect'], 'email'],
            'unknown email' => [['email' => 'unknown@example.test', 'password' => 'password'], 'email'],
            'missing email' => [['password' => 'password'], 'email'],
            'invalid email' => [['email' => 'invalid', 'password' => 'password'], 'email'],
            'missing password' => [['email' => 'member@example.test'], 'password'],
            'invalid remember' => [['email' => 'member@example.test', 'password' => 'password', 'remember' => 'invalid'], 'remember'],
        ];
    }

    #[DataProvider('invalidInput')]
    public function test_invalid_input_is_rejected_without_flashing_password(array $input, string $field): void
    {
        User::factory()->create(['email' => 'member@example.test']);
        $this->from(route('login'))->post(route('login.store'), $input)->assertRedirect(route('login'))
            ->assertSessionHasErrors($field)->assertSessionMissing('_old_input.password');
        if (isset($input['email'])) {
            $this->assertSame($input['email'], session()->getOldInput('email'));
        }
        $this->assertGuest();
    }

    public function test_credential_errors_are_generic_and_password_is_never_rendered(): void
    {
        User::factory()->create(['email' => 'member@example.test']);
        foreach (['member@example.test', 'unknown@example.test'] as $email) {
            $this->from('/login')->post('/login', ['email' => $email, 'password' => 'bad-secret'])
                ->assertSessionHasErrors(['email' => 'Invalid email or password.']);
            $this->get('/login')->assertSee($email)->assertDontSee('bad-secret');
        }
    }

    public function test_five_failed_attempts_lock_normalized_email_and_ip_for_sixty_seconds(): void
    {
        User::factory()->create(['email' => 'member@example.test']);
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => $i % 2 ? ' MEMBER@example.test ' : 'member@example.test', 'password' => 'wrong'])
                ->assertSessionHasErrors(['email' => 'Invalid email or password.']);
        }
        $this->post('/login', ['email' => 'member@example.test', 'password' => 'password'])
            ->assertSessionHasErrors('email');
        $this->assertStringContainsString('Too many login attempts', session('errors')->first('email'));
        $this->assertGuest();
        $this->travel(61)->seconds();
        $this->post('/login', ['email' => 'member@example.test', 'password' => 'password'])->assertRedirect(route('dashboard'));
        $this->assertAuthenticated();
    }

    public function test_success_clears_failure_counter_and_other_identities_are_independent(): void
    {
        $user = User::factory()->create(['email' => 'member@example.test']);
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => 'other@example.test', 'password' => 'wrong']);
        }
        $this->post('/login', ['email' => $user->email, 'password' => 'wrong']);
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('dashboard'));
        $this->assertSame(0, RateLimiter::attempts('login:'.hash('sha256', $user->email.'|127.0.0.1')));
        $this->post('/logout');
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.5'])
            ->post('/login', ['email' => 'other@example.test', 'password' => 'wrong']);
        $this->assertSame('Invalid email or password.', session('errors')->first('email'));
    }

    public function test_remember_me_sets_cookie_and_authenticates_without_session(): void
    {
        $user = User::factory()->create(['remember_token' => null]);
        $response = $this->post('/login', ['email' => $user->email, 'password' => 'password', 'remember' => '1']);
        $cookieName = Auth::guard()->getRecallerName();
        $response->assertCookie($cookieName);
        $this->assertNotEmpty($user->fresh()->remember_token);
        $cookie = $response->getCookie($cookieName)->getValue();
        session()->flush();
        Auth::forgetGuards();
        $this->withCookie($cookieName, $cookie)->get(route('dashboard'))->assertOk();
        $this->assertTrue(Auth::viaRemember());
    }

    public function test_unchecked_remember_me_does_not_issue_recaller(): void
    {
        $user = User::factory()->create();
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertCookieMissing(Auth::guard()->getRecallerName());
    }

    public static function unsafeDestinations(): array
    {
        return array_map(fn ($url) => [$url], [
            'https://evil.example/customer/dashboard', '//evil.example',
            'http://localhost.evil.example/customer/dashboard',
            'http://localhost/provider/dashboard', 'http://localhost/admin/dashboard',
            'http://localhost/customer/../admin/dashboard', 'http://localhost/logout',
        ]);
    }

    #[DataProvider('unsafeDestinations')]
    public function test_unsafe_or_cross_role_redirects_are_discarded(string $url): void
    {
        $user = User::factory()->create();
        $this->withSession(['url.intended' => $url])->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('dashboard'))->assertSessionMissing('url.intended');
    }

    public function test_same_role_intended_destination_is_preserved(): void
    {
        $user = User::factory()->create();
        $this->get(route('profile.edit'))->assertRedirect(route('login'))->assertSessionHas('status', 'Please log in to continue.');
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('profile.edit'));
    }

    #[DataProvider('roles')]
    public function test_newly_registered_users_can_authenticate(string $role, string $destination): void
    {
        if ($role === 'admin') {
            $this->post('/register', ['account_type' => 'admin'])->assertSessionHasErrors('account_type');
            $this->assertDatabaseCount('users', 0);

            return;
        }
        $this->post('/register', [
            'name' => 'New Member', 'email' => 'new@example.test', 'phone' => '01712345678',
            'account_type' => $role, 'password' => 'safe-password', 'password_confirmation' => 'safe-password', 'terms' => 'on',
        ])->assertRedirect(route('login'));
        $this->post('/login', ['email' => 'new@example.test', 'password' => 'safe-password'])->assertRedirect(route($destination));
        $this->assertAuthenticated();
    }

    public function test_landing_navigation_reflects_authentication(): void
    {
        $this->get('/')->assertOk()->assertSee('Register')->assertDontSee('Log out');
        $this->actingAs(User::factory()->create())->get('/')->assertOk()->assertSee('Log out')->assertSee(route('dashboard'));
    }
}
