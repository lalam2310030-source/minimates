<?php

/* Feature: Login. Render the login page, verify credentials and rotate the session. */

namespace App\Features\Login;

use App\Features\Auth\AccountDestination;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class LoginController
{
    public function index(): View
    {
        return view('features.login.index');
    }

    public function login(LoginRequest $request): RedirectResponse
    {
        $key = $request->throttleKey();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages([
                'email' => 'Too many login attempts. Please try again in '.RateLimiter::availableIn($key).' seconds.',
            ]);
        }
        if (! Auth::attemptWhen(
            $request->safe()->only(['email', 'password']),
            fn (User $user) => in_array($user->account_type, ['customer', 'provider', 'admin'], true),
            $request->boolean('remember'),
        )) {
            RateLimiter::hit($key, 60);
            throw ValidationException::withMessages(['email' => 'Invalid email or password.']);
        }
        RateLimiter::clear($key);
        $request->session()->regenerate();

        $fallback = AccountDestination::url($request->user());
        $intended = $request->session()->pull('url.intended');
        // Only known, same-role routes can become post-login destinations.
        $allowed = AccountDestination::allowedUrls($request->user());

        return redirect()->to(is_string($intended) && in_array($intended, $allowed, true) ? $intended : $fallback)
            ->with('status', 'You are now logged in.');
    }
}
