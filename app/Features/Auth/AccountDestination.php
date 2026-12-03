<?php

namespace App\Features\Auth;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\HttpException;

class AccountDestination
{
    public static function url(User $user): string
    {
        return self::allowedUrls($user)[0];
    }

    public static function allowedUrls(User $user): array
    {
        $routes = match ($user->account_type) {
            'customer' => ['dashboard', 'profile.edit', 'bidding-posts.index'],
            'provider' => ['provider.dashboard', 'provider.profile.edit', 'provider.tasks.index', 'provider.bids.index'],
            'admin' => ['admin.home', 'admin.dashboard'],
            default => abort(403, 'You are not authorized to access this page.'),
        };

        return array_map(fn (string $name) => route($name), $routes);
    }

    public static function intended(User $user, mixed $intended): string
    {
        $fallback = self::url($user);
        $base = rtrim(url('/'), '/');
        if (! is_string($intended) || ! str_starts_with($intended, $base.'/')
            || preg_match('/[\x00-\x20\x7f]/', $intended)) {
            return $fallback;
        }
        // Resolve a local GET route, including installations under an XAMPP subdirectory.
        $relative = substr($intended, strlen($base));
        try {
            $route = Route::getRoutes()->match(Request::create($relative, 'GET'));
        } catch (HttpException) {
            return $fallback;
        }
        $middleware = $route->gatherMiddleware();
        $roleMiddleware = $user->isAdmin() ? 'admin' : 'role:'.$user->account_type;

        $hasRole = in_array($roleMiddleware, $middleware, true)
            || (! $user->isAdmin() && in_array('role:member', $middleware, true));

        return in_array('auth', $middleware, true) && $hasRole
            ? $intended : $fallback;
    }
}
