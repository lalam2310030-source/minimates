<?php

namespace App\Features\AdminAuth;

use App\Features\Auth\LoginSession;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

class AdminLoginController
{
    public function showLoginForm(): View
    {
        return view('features.admin-auth.login', ['feature' => 'admin-auth']);
    }

    public function login(AdminLoginRequest $request, LoginSession $session): RedirectResponse
    {
        return $session->authenticate($request, 'admin');
    }
}
