<?php

use App\Features\Auth\LogoutController;
use App\Features\Catalog\CatalogController;
use App\Features\Login\LoginController;
use App\Features\Registration\RegistrationController;
use Illuminate\Support\Facades\Route;

Route::get('/', [CatalogController::class, 'home'])->name('home');
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'index'])->name('login');
    Route::post('/login', [LoginController::class, 'login'])->name('login.store');
    Route::get('/register', [RegistrationController::class, 'index'])->name('register');
    Route::post('/register', [RegistrationController::class, 'register'])
        ->middleware('throttle:10,1')->name('register.store');
});
Route::get('/register.php', fn () => redirect()->route('register', [], 301));
Route::post('/logout', LogoutController::class)->middleware('auth')->name('logout');

// Preserve catalog placeholders until that feature is integrated.
Route::get('/services', fn () => 'Service catalog coming soon')->name('services.index');
Route::get('/services/details', fn () => 'Service details coming soon')->name('services.show');

// Minimal authenticated fallbacks; complete dashboards belong to later features.
Route::middleware(['auth', 'role:customer'])->group(function () {
    Route::view('/customer/dashboard', 'features.login.account', ['pageTitle' => 'Customer dashboard'])->name('dashboard');
    Route::view('/customer/profile', 'features.login.account', ['pageTitle' => 'Customer profile'])->name('profile.edit');
    Route::view('/customer/bidding-posts', 'features.login.account', ['pageTitle' => 'Service requests'])->name('bidding-posts.index');
});
Route::middleware(['auth', 'role:provider'])->group(function () {
    Route::view('/provider/dashboard', 'features.login.account', ['pageTitle' => 'Provider dashboard'])->name('provider.dashboard');
    Route::view('/provider/profile', 'features.login.account', ['pageTitle' => 'Provider profile'])->name('provider.profile.edit');
});
Route::view('/admin/dashboard', 'features.login.account', ['pageTitle' => 'Admin dashboard'])
    ->middleware(['auth', 'role:admin'])->name('admin.dashboard');
