<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LandingRoleLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_landing_exposes_member_entry_points_and_preserves_separate_admin_login(): void
    {
        $this->get('/')->assertOk()->assertSee('Login as Role')
            ->assertSee(route('login', ['role' => 'customer']), false)
            ->assertSee(route('login', ['role' => 'provider']), false)
            ->assertDontSee('Admin Login');
        foreach (['customer', 'provider'] as $role) {
            $this->get(route('login', ['role' => $role]))->assertOk()
                ->assertSee(ucfirst($role).' Login')
                ->assertSee(route('login.store'), false)->assertSee('name="_token"', false);
        }
        $this->get(route('admin.login'))->assertOk()->assertSee(route('admin.login.submit'), false);
    }

    #[DataProvider('roles')]
    public function test_role_intent_cannot_override_database_role(string $role, string $destination): void
    {
        $user = User::factory()->create(['account_type' => $role, 'password' => 'secret-password']);
        $this->post(route('login.store'), [
            'email' => $user->email, 'password' => 'secret-password', 'role' => 'admin', 'account_type' => 'admin',
        ])->assertRedirect(route($destination));
        $this->assertAuthenticatedAs($user);
        $this->assertSame($role, $user->fresh()->account_type);
        $this->get(route('login', ['role' => 'provider']))->assertRedirect(route($destination));
        $this->post(route('logout'))->assertRedirect();
        $this->assertGuest();
    }

    public static function roles(): array
    {
        return [['customer', 'dashboard'], ['provider', 'provider.dashboard'], ['admin', 'admin.home']];
    }

    public function test_invalid_role_is_not_rendered_as_a_login_role(): void
    {
        $this->get('/login?role=admin')->assertOk()->assertDontSee('Admin Login');
        $this->get('/login?role[]=provider')->assertOk()->assertDontSee('Provider Login');
    }
}
