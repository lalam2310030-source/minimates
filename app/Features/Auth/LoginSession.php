<?php

namespace App\Features\Auth;

use App\Features\Login\LoginRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class LoginSession
{
    public function authenticate(LoginRequest $request, ?string $requiredRole = null): RedirectResponse
    {
        $credentials = $request->safe()->only(['email', 'password']);
        if ($requiredRole !== null) {
            $credentials['account_type'] = $requiredRole;
        }
        // The role constraint is applied before a session can be authenticated.
        if (! Auth::attempt($credentials)) {
            throw ValidationException::withMessages(['email' => 'Invalid email or password.']);
        }
        if (! $request->user()->isAdmin() && ! $request->user()->isActive()) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            throw ValidationException::withMessages(['email' => 'Invalid email or password.']);
        }
        $request->session()->regenerate();

        return redirect()->to(AccountDestination::intended($request->user(), $request->session()->pull('url.intended')));
    }
}
