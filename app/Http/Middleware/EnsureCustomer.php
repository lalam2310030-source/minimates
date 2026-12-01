<?php

/*
 * Feature: Customer authorization.
 * How it works: Rejects authenticated provider accounts from routes reserved for customers.
 */

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class EnsureCustomer
{
    public function handle(Request $request, Closure $next)
    {
        abort_unless($request->user()?->account_type === 'customer', 403);

        return $next($request);
    }
}
