<?php

/* Feature: Login regression tests. Exercise permitted workflows and reject invalid input. */

namespace Tests\Feature\Login;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_renders_only_its_form_and_feature_assets(): void
    {
        $this->get(route('login'))->assertOk()->assertViewIs('features.login.index')
            ->assertSee('id="login-email"', false)->assertSee('name="_token"', false)
            ->assertSee('data-password-toggle="login-password"', false)
            ->assertSee('features/login/login.css')->assertSee('features/login/login.js')
            ->assertDontSee('features/registration/registration.css')->assertDontSee('features/registration/registration.js')
            ->assertDontSee('id="register-name"', false);
    }

    #[DataProvider('roles')]
    public function test_login_normalizes_email_and_preserves_role_redirects(string $role, string $destination): void
    {
        $user = User::factory()->create(['email' => 'member@example.test', 'account_type' => $role]);
        $this->post(route('login.store'), ['email' => '  MEMBER@example.test  ', 'password' => 'password'])
            ->assertRedirect(route($destination));
        $this->assertAuthenticatedAs($user);
    }

    public static function roles(): array
    {
        return [['customer', 'dashboard'], ['provider', 'provider.dashboard']];
    }

    public function test_login_preserves_intended_destination_and_regenerates_session(): void
    {
        $user = User::factory()->create();
        $this->get(route('profile.edit'))->assertRedirect(route('login'));
        $session = app('session.store');
        $oldId = $session->getId();
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('profile.edit'));
        $this->assertAuthenticatedAs($user);
        $this->assertNotSame($oldId, $session->getId());
    }

    public function test_invalid_credentials_are_rejected_without_flashing_passwords(): void
    {
        $user = User::factory()->create();
        $this->from(route('login'))->post(route('login.store'), ['email' => $user->email, 'password' => 'incorrect'])
            ->assertRedirect(route('login'))->assertSessionHasErrors('email')
            ->assertSessionHasInput('email', $user->email)->assertSessionMissing('_old_input.password');
        $this->assertGuest();
    }

    public function test_missing_login_fields_are_rejected(): void
    {
        $this->post(route('login.store'), [])->assertSessionHasErrors(['email', 'password']);
        $this->assertGuest();
    }

    public function test_login_throttle_is_preserved(): void
    {
        for ($attempt = 0; $attempt < 6; $attempt++) {
            $this->post(route('login.store'), ['email' => 'absent@example.test', 'password' => 'incorrect'])
                ->assertSessionHasErrors('email');
        }
        $this->post(route('login.store'), ['email' => 'absent@example.test', 'password' => 'incorrect'])
            ->assertStatus(429);
    }
}
