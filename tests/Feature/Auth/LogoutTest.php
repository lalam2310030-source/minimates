<?php

/* Feature: Auth regression tests. Exercise permitted workflows and reject invalid input. */

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
