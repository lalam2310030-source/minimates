<?php

/* Feature: Shared authentication. End authentication, invalidate the session and rotate the CSRF token. */

namespace App\Features\Auth;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class LogoutController
{
    public function __invoke(Request $request): RedirectResponse
    {
        // Logout: remove authentication, invalidate session data, and rotate the CSRF token.
        $isAdmin = $request->user()?->isAdmin();
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route($isAdmin ? 'admin.login' : 'login');
    }
}
