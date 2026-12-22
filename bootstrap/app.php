<?php

use App\Features\Auth\AccountDestination;
use App\Http\Middleware\EnsureActiveAccount;
use App\Http\Middleware\EnsureAdmin;
use App\Http\Middleware\RoleMiddleware;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [EnsureActiveAccount::class]);
        $middleware->alias(['role' => RoleMiddleware::class, 'admin' => EnsureAdmin::class]);
        $middleware->redirectUsersTo(fn (Request $request) => AccountDestination::url($request->user()));
        $middleware->redirectGuestsTo(function (Request $request) {
            $request->session()->flash('status', 'Please log in to continue.');

            return route($request->is('admin', 'admin/*') ? 'admin.login' : 'login');
        });
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
