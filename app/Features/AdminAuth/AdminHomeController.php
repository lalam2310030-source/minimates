<?php

namespace App\Features\AdminAuth;

use Illuminate\Contracts\View\View;

class AdminHomeController
{
    public function index(): View
    {
        return view('features.admin-auth.home', ['feature' => 'admin-auth']);
    }
}
