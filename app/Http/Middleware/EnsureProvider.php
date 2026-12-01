<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class EnsureProvider
{
    public function handle(Request $request, Closure $next)
    {
        abort_unless($request->user()?->account_type === 'provider', 403);

        return $next($request);
    }
}
