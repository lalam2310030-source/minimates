<?php

use App\Features\Auth\LogoutController;
use App\Features\Catalog\CatalogController;
use App\Features\Login\LoginController;
use App\Features\Registration\RegistrationController;
use Illuminate\Support\Facades\Route;

Route::get('/', [CatalogController::class, 'home'])->name('home');
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'index'])->name('login');
    Route::post('/login', [LoginController::class, 'login'])->middleware('throttle:6,1')->name('login.store');
    Route::get('/register', [RegistrationController::class, 'index'])->name('register');
    Route::post('/register', [RegistrationController::class, 'register'])
        ->middleware('throttle:10,1')->name('register.store');
});
Route::get('/register.php', fn () => redirect()->route('register', [], 301));
Route::post('/logout', LogoutController::class)->middleware('auth')->name('logout');

// Preserve catalog placeholders until that feature is integrated.
Route::get('/services', [CatalogController::class, 'index'])->name('services.index');
Route::get('/services/details', [CatalogController::class, 'show'])->name('services.show');
Route::get('/profile-photos/{filename}', [\App\Features\Profile\ProfileController::class, 'photo'])->name('profile.photo');
Route::get('/customer/service-details.php', fn (\Illuminate\Http\Request $request) => redirect()->route('services.show', $request->query(), 301));
Route::get('/customer/profile.php', fn () => redirect()->route('profile.edit', [], 301));

// Minimal authenticated fallbacks; complete dashboards belong to later features.
Route::middleware(['auth', 'role:customer'])->group(function () {
    Route::get('/customer/dashboard', \App\Features\Dashboard\DashboardController::class)->name('dashboard');
    Route::get('/customer/profile', [\App\Features\Profile\ProfileController::class, 'edit'])->name('profile.edit');
    Route::post('/customer/profile', [\App\Features\Profile\ProfileController::class, 'update'])->name('profile.update');
    Route::get('/customer/bidding-posts', [\App\Features\BiddingPosts\BiddingPostController::class, 'index'])->name('bidding-posts.index');
    Route::post('/customer/bidding-posts', [\App\Features\BiddingPosts\BiddingPostController::class, 'store'])->name('bidding-posts.store');
    Route::get('/customer/bidding-posts/{post}', [\App\Features\BiddingPosts\BiddingPostController::class, 'show'])->whereNumber('post')->name('bidding-posts.show');
    Route::get('/customer/bookings/create', [\App\Features\Booking\BookingController::class, 'create'])->name('bookings.create');
    Route::get('/customer/bookings', [\App\Features\Booking\BookingController::class, 'index'])->name('bookings.index');
    Route::post('/customer/bookings', [\App\Features\Booking\BookingController::class, 'store'])->name('bookings.store');
    Route::get('/customer/bookings/{booking}', [\App\Features\Booking\BookingController::class, 'show'])->name('bookings.show');
});
Route::middleware(['auth', 'role:provider'])->group(function () {
    Route::get('/provider/dashboard', \App\Features\Provider\ProviderDashboardController::class)->name('provider.dashboard');
    Route::get('/provider/profile', [\App\Features\Provider\ProviderProfileController::class, 'edit'])->name('provider.profile.edit');
    Route::put('/provider/profile', [\App\Features\Provider\ProviderProfileController::class, 'update'])->name('provider.profile.update');
    Route::get('/provider/tasks', [\App\Features\Provider\TaskDiscoveryController::class, 'index'])->name('provider.tasks.index');
    Route::get('/provider/tasks/{post}', [\App\Features\Provider\TaskDiscoveryController::class, 'show'])->whereNumber('post')->name('provider.tasks.show');
    Route::get('/provider/bids', \App\Features\Provider\BidHistoryController::class)->name('provider.bids.index');
    Route::get('/provider/tasks/{post}/bid', [\App\Features\ProviderBidding\ProviderBidController::class, 'create'])->whereNumber('post')->name('provider.bids.create');
    Route::post('/provider/tasks/{post}/bid', [\App\Features\ProviderBidding\ProviderBidController::class, 'store'])->whereNumber('post')->name('provider.bids.store');
    Route::get('/provider/bids/{bid}', [\App\Features\ProviderBidding\ProviderBidController::class, 'show'])->whereNumber('bid')->name('provider.bids.show');
    Route::patch('/provider/bids/{bid}/withdraw', [\App\Features\ProviderBidding\ProviderBidController::class, 'withdraw'])->whereNumber('bid')->name('provider.bids.withdraw');
});
Route::view('/admin/dashboard', 'features.login.account', ['pageTitle' => 'Admin dashboard'])
    ->middleware(['auth', 'role:admin'])->name('admin.dashboard');
