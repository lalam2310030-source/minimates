<?php

/* Feature: Login. Render the login page, verify credentials and rotate the session. */

namespace App\Features\Login;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class LoginController
{
    public function index(): View
    {
        return view('features.login.index');
    }

    public function login(LoginRequest $request): RedirectResponse
    {
        // Login step 1: verify credentials using the shared hashed-password policy.
        if (! Auth::attempt($request->safe()->only(['email', 'password']))) {
            throw ValidationException::withMessages(['email' => 'Invalid email or password.']);
        }
        // Login step 2: rotate the session ID before redirecting to the intended page.
        $request->session()->regenerate();

        $provider = $request->user()->account_type === 'provider';
        $fallback = route($provider ? 'provider.dashboard' : 'dashboard');
        $intended = $request->session()->get('url.intended');
        // Drop external destinations and destinations reserved for the other account role.
        if (is_string($intended)) {
            $path = parse_url($intended, PHP_URL_PATH) ?: '/';
            $basePath = rtrim(parse_url(url('/'), PHP_URL_PATH) ?: '', '/');
            $otherRole = $basePath.($provider ? '/customer/' : '/provider/');
            if (! str_starts_with($intended, rtrim(url('/'), '/').'/') || str_starts_with($path.'/', $otherRole)) {
                $request->session()->forget('url.intended');
            }
        }

        return redirect()->intended($fallback);
    }
}
