<?php

/* Feature: Auth regression tests. Exercise permitted workflows and reject invalid input. */

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class LogoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_logout_invalidates_session_and_rotates_csrf_token(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->withSession(['private_marker' => 'secret']);
        $session = app('session.store');
        $session->regenerateToken();
        $oldToken = $session->token();
        $oldId = $session->getId();
        $this->post(route('logout'))->assertRedirect(route('login'))->assertSessionMissing('private_marker');
        $this->assertGuest();
        $this->assertNotSame($oldId, $session->getId());
        $this->assertNotSame($oldToken, $session->token());
        $this->get(route('dashboard'))->assertRedirect(route('login'));
    }

    public function test_logout_requires_authentication_and_post(): void
    {
        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->get(route('logout'))->assertStatus(405);
    }

    public function test_logout_revokes_remember_token_and_expires_cookie(): void
    {
        $user = User::factory()->create();
        $login = $this->post('/login', ['email' => $user->email, 'password' => 'password', 'remember' => '1']);
        $token = $user->fresh()->remember_token;
        $cookie = Auth::guard()->getRecallerName();
        $this->withCookie($cookie, $login->getCookie($cookie)->getValue())->post('/logout')->assertCookieExpired($cookie)
            ->assertSessionHas('status', 'You have been logged out successfully.');
        $this->assertNotSame($token, $user->fresh()->remember_token);
        $this->assertGuest();
    }

    public function test_login_and_logout_reject_requests_without_csrf_tokens(): void
    {
        // Exercise the real middleware outside Laravel's testing-only CSRF exemption.
        $this->app->instance('env', 'local');
        $user = User::factory()->create();
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertStatus(419);
        $this->assertGuest();
        $this->actingAs($user)->post('/logout')->assertStatus(419);
        $this->assertAuthenticatedAs($user);
    }
}
