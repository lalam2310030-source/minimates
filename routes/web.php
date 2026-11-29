<?php

use App\Features\Catalog\CatalogController;
use App\Features\Registration\RegistrationController;
use Illuminate\Support\Facades\Route;

// ===============================
// Landing Page
// ===============================

Route::get('/', [CatalogController::class, 'home'])
    ->name('home');

// ===============================
// Temporary Authentication Routes
// ===============================

Route::get('/login', function () {
    if (session('registered')) {
        return view('features.registration.success');
    }

    return 'Login feature coming soon';
})->name('login');

Route::get('/register', [RegistrationController::class, 'index'])->name('register');
Route::post('/register', [RegistrationController::class, 'register'])
    ->middleware('throttle:10,1')->name('register.store');

Route::get('/register.php', fn () => redirect()->route('register', [], 301));

// ===============================
// Temporary Service Catalog Routes
// ===============================

Route::get('/services', function () {
    return 'Service catalog coming soon';
})->name('services.index');

Route::get('/services/details', function () {
    return 'Service details coming soon';
})->name('services.show');

// ===============================
// Temporary Customer Routes
// ===============================

Route::get('/customer/bidding-posts', function () {
    return 'Bidding feature coming soon';
})->name('bidding-posts.index');

Route::get('/customer/dashboard', function () {
    return 'Customer dashboard coming soon';
})->name('dashboard');

Route::get('/customer/profile', function () {
    return 'Customer profile coming soon';
})->name('profile.edit');

// ===============================
// Temporary Provider Routes
// ===============================

Route::get('/provider/dashboard', function () {
    return 'Provider dashboard coming soon';
})->name('provider.dashboard');

Route::get('/provider/profile', function () {
    return 'Provider profile coming soon';
})->name('provider.profile.edit');
