<?php

/*
 * Feature: Application services.
 * How it works: Registers application-wide services and boot hooks; no custom bindings are required yet.
 */

namespace App\Providers;

use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::define('manage-platform', fn (User $user) => $user->isAdmin());
        foreach (['financial-initiate' => 20, 'financial-checkout' => 20, 'financial-refund' => 5, 'financial-cash' => 20, 'provider-commission' => 20] as $name => $maximum) {
            RateLimiter::for($name, fn (Request $request) => Limit::perHour($maximum)->by($name.':'.$request->user()->id));
        }
    }
}
