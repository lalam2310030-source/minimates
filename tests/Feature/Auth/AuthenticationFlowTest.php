<?php

/* Feature: Auth regression tests. Exercise permitted workflows and reject invalid input. */

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthenticationFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_can_register_login_and_logout(): void
    {
        $this->post('/register', [
            'name' => 'Test Customer', 'email' => 'CUSTOMER@example.com',
            'phone' => '01712345678', 'account_type' => 'customer',
            'password' => 'secret-password', 'password_confirmation' => 'secret-password', 'terms' => 'on',
        ])->assertRedirect(route('login'));

        $user = User::where('email', 'customer@example.com')->firstOrFail();
        $this->assertTrue(Hash::check('secret-password', $user->password));
        $this->post('/login', ['email' => 'CUSTOMER@example.com', 'password' => 'secret-password'])
            ->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
        $this->get('/customer/dashboard')->assertOk()->assertSee('Test Customer');
        $this->post('/logout')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_customer_pages_require_login_and_customer_role(): void
    {
        foreach (['dashboard', 'profile', 'bidding-posts'] as $page) {
            $this->get('/customer/'.$page)->assertRedirect(route('login'));
        }
        $this->actingAs(User::factory()->create(['account_type' => 'provider']));
        foreach (['dashboard', 'profile', 'bidding-posts'] as $page) {
            $this->get('/customer/'.$page)->assertForbidden();
        }
    }
}
