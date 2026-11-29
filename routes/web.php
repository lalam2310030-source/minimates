<?php

use App\Features\Catalog\CatalogController;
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
    return 'Login feature coming soon';
})->name('login');

Route::get('/register', function () {
    return 'Registration feature coming soon';
})->name('register');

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
