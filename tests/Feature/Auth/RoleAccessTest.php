<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RoleAccessTest extends TestCase
{
    use RefreshDatabase;

    public static function protectedRoutes(): array
    {
        return [
            ['dashboard', 'customer'], ['profile.edit', 'customer'], ['bidding-posts.index', 'customer'],
            ['provider.dashboard', 'provider'], ['provider.profile.edit', 'provider'], ['admin.dashboard', 'admin'],
        ];
    }

    #[DataProvider('protectedRoutes')]
    public function test_guests_cannot_access_private_routes(string $route, string $role): void
    {
        $this->get(route($route))->assertRedirect(route($role === 'admin' ? 'admin.login' : 'login'));
    }

    #[DataProvider('protectedRoutes')]
    public function test_all_roles_are_checked_on_backend(string $route, string $allowed): void
    {
        foreach (['customer', 'provider', 'admin'] as $role) {
            $this->actingAs(User::factory()->create(['account_type' => $role]));
            $response = $this->get(route($route));
            if ($role === $allowed) {
                $response->assertOk()->assertHeader('Cache-Control', 'no-store, private');
            } else {
                $response->assertForbidden();
            }
        }
    }
}
