<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RoleMiddleware
{
    public function handle(Request $request, Closure $next, string $role): Response
    {
        $allowed = $role === 'member' ? in_array($request->user()?->account_type, ['customer', 'provider'], true) : $request->user()?->account_type === $role;
        abort_unless($allowed, 403, 'You are not authorized to access this page.');

        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
