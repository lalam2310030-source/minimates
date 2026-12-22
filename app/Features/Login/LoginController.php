<?php

/* Feature: Login. Render the login page, verify credentials and rotate the session. */

namespace App\Features\Login;

use App\Features\Auth\LoginSession;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

class LoginController
{
    public function index(): View
    {
        return view('features.login.index');
    }

    public function login(LoginRequest $request, LoginSession $session): RedirectResponse
    {
        return $session->authenticate($request);
    }
}
