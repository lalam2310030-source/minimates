<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class EnsureActiveAccount
{
    public function handle(Request $request, Closure $next)
    {
        if (! in_array('auth', $request->route()?->gatherMiddleware() ?? [], true)) {
            return $next($request);
        }
        // Re-read persisted state on each request, including pre-suspension sessions.
        $user = $request->user();
        if ($user && ! $user->isAdmin() && ! $user->fresh()?->isActive()) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            if ($request->expectsJson()) {
                abort(403, 'Your account is suspended. Contact platform support.');
            }

            return redirect()->route('login')->withErrors(['email' => 'Your account is suspended. Contact platform support.']);
        }

        return $next($request);
    }
}
