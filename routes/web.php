<?php

use App\Features\AdminAnalytics\AdminAnalyticsController;
use App\Features\AdminAssignments\AdminAssignmentController;
use App\Features\AdminAuth\AdminLoginController;
use App\Features\AdminBookings\AdminBookingController;
use App\Features\AdminCommission\AdminFinanceController;
use App\Features\AdminCommission\CommissionManagementController;
use App\Features\AdminDashboard\AdminAuditController;
use App\Features\AdminDashboard\AdminDashboardController;
use App\Features\AdminDisputes\AdminDisputeController;
use App\Features\AdminFinancialAnalytics\AdminFinancialController;
use App\Features\AdminManagement\AdminAccountController;
use App\Features\AdminManagement\AdminModerationController;
use App\Features\AdminPayments\AdminPaymentController;
use App\Features\AdminPayouts\AdminPayoutController;
use App\Features\AdminRefunds\AdminRefundController;
use App\Features\AdminReports\AdminReportController;
use App\Features\AdminTasks\AdminBidController;
use App\Features\AdminTasks\AdminTaskController;
use App\Features\AdminUsers\AdminUserController;
use App\Features\AdminVerification\AdminVerificationController;
use App\Features\Auth\LogoutController;
use App\Features\BidAcceptance\BidAcceptanceController;
use App\Features\BiddingPosts\BiddingPostController;
use App\Features\Booking\BookingController;
use App\Features\Catalog\CatalogController;
use App\Features\Dashboard\DashboardController;
use App\Features\Disputes\DisputeController;
use App\Features\Disputes\DisputeEvidenceController;
use App\Features\Disputes\DisputeResponseController;
use App\Features\Login\LoginController;
use App\Features\Messaging\ConversationController;
use App\Features\Messaging\MessageController;
use App\Features\Notifications\NotificationController;
use App\Features\PaymentMethods\CashController;
use App\Features\Payments\PaymentController;
use App\Features\Profile\ProfileController;
use App\Features\Provider\BidHistoryController;
use App\Features\Provider\NearbyRequestController;
use App\Features\Provider\ProviderDashboardController;
use App\Features\Provider\ProviderProfileController;
use App\Features\Provider\TaskDiscoveryController;
use App\Features\ProviderAvailability\ScheduleController;
use App\Features\ProviderBidding\ProviderBidController;
use App\Features\ProviderCommission\CommissionController;
use App\Features\ProviderEarnings\EarningsController;
use App\Features\ProviderInvitations\InvitationController;
use App\Features\ProviderMatching\ProviderMatchingController;
use App\Features\ProviderPayouts\ProviderPayoutController;
use App\Features\ProviderVerification\ProviderVerificationController;
use App\Features\Refunds\RefundController;
use App\Features\Registration\RegistrationController;
use App\Features\Reports\ReportController;
use App\Features\Reviews\ReviewController;
use App\Features\TaskAssignment\CustomerAssignmentController;
use App\Features\TaskAssignment\ProviderAssignmentController;
use App\Features\TaskProgress\CustomerCompletionController;
use App\Features\TaskProgress\TaskProgressController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'role:provider'])->prefix('provider/assignments/{assignment}')->whereNumber('assignment')->group(function () {
    Route::get('/progress', [TaskProgressController::class, 'show'])->name('provider.task-progress.show');
    Route::post('/start', [TaskProgressController::class, 'start'])->defaults('progressAction', 'start')->name('provider.task-progress.start');
    Route::post('/progress', [TaskProgressController::class, 'storeUpdate'])->defaults('progressAction', 'addProgress')->name('provider.task-progress.update');
    Route::post('/completion', [TaskProgressController::class, 'submitCompletion'])->defaults('progressAction', 'submitCompletion')->name('provider.task-progress.completion');
});
Route::middleware(['auth', 'role:customer'])->prefix('customer/assignments/{assignment}')->whereNumber('assignment')->group(function () {
    Route::get('/progress', [CustomerCompletionController::class, 'show'])->name('customer.task-progress.show');
    Route::post('/confirm-completion', [CustomerCompletionController::class, 'confirm'])->defaults('progressAction', 'confirmCompletion')->name('customer.task-progress.confirm');
    Route::post('/request-revision', [CustomerCompletionController::class, 'requestRevision'])->defaults('progressAction', 'requestRevision')->name('customer.task-progress.revision');
});

Route::get('/', [CatalogController::class, 'home'])->name('home');
Route::middleware('guest')->group(function () {
    Route::get('/admin/login', [AdminLoginController::class, 'showLoginForm'])->name('admin.login');
    Route::post('/admin/login', [AdminLoginController::class, 'login'])->middleware('throttle:6,1')->name('admin.login.submit');
    Route::get('/login', [LoginController::class, 'index'])->name('login');
    Route::post('/login', [LoginController::class, 'login'])->middleware('throttle:6,1')->name('login.store');
    Route::get('/register', [RegistrationController::class, 'index'])->name('register');
    Route::post('/register', [RegistrationController::class, 'register'])
        ->middleware('throttle:10,1')->name('register.store');
});
Route::get('/register.php', fn () => redirect()->route('register', [], 301));
Route::post('/logout', LogoutController::class)->middleware('auth')->name('logout');
Route::middleware('auth')->group(function () {
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::patch('/notifications/{notification}/read', [NotificationController::class, 'markRead'])->name('notifications.read');
    Route::get('/messages', [ConversationController::class, 'index'])->name('messages.index');
    Route::get('/messages/assignments/{assignment}', [ConversationController::class, 'show'])->whereNumber('assignment')->name('messages.show');
    Route::post('/messages/conversations/{conversation}', [MessageController::class, 'store'])->whereNumber('conversation')->name('messages.store');
});

Route::middleware(['auth', 'role:customer'])->group(function () {
    Route::post('/payments/{payment}/cash-arrangement', [CashController::class, 'arrange'])->whereNumber('payment')->middleware('throttle:financial-checkout')->name('payments.cash-arrangement');
    Route::get('/payments', [PaymentController::class, 'index'])->name('payments.index');
    Route::post('/payments/initiate', [PaymentController::class, 'initiate'])->middleware('throttle:financial-initiate')->name('payments.initiate');
    Route::get('/payments/{payment}', [PaymentController::class, 'show'])->whereNumber('payment')->name('payments.show');
    foreach (['success', 'failure'] as $result) {
        Route::post('/payments/{payment}/simulate-'.$result, [PaymentController::class, 'simulate'])->whereNumber('payment')->defaults('simulationResult', $result)->middleware('throttle:financial-checkout')->name('payments.simulate-'.$result);
    }
    Route::get('/payments/{payment}/refund', [RefundController::class, 'create'])->whereNumber('payment')->name('refunds.create');
    Route::post('/payments/{payment}/refund', [RefundController::class, 'store'])->whereNumber('payment')->middleware('throttle:financial-refund')->name('refunds.store');
    Route::get('/refunds/{refund}', [RefundController::class, 'show'])->whereNumber('refund')->name('refunds.show');
});
Route::middleware(['auth', 'role:provider'])->group(function () {
    Route::get('/provider/commissions', [CommissionController::class, 'index'])->name('provider.commissions.index');
    Route::get('/provider/commissions/{obligation}', [CommissionController::class, 'show'])->whereNumber('obligation')->name('provider.commissions.show');
    Route::get('/provider/commissions/{obligation}/checkout', [CommissionController::class, 'show'])->whereNumber('obligation')->name('provider.commissions.checkout');
    Route::get('/provider/commissions/{obligation}/receipt', [CommissionController::class, 'show'])->whereNumber('obligation')->name('provider.commissions.receipt');
    Route::post('/provider/commissions/{obligation}/initiate', [CommissionController::class, 'initiate'])->whereNumber('obligation')->middleware('throttle:provider-commission')->name('provider.commissions.initiate');
    Route::get('/provider/commissions/{obligation}/attempts/{attempt}', [CommissionController::class, 'attempt'])->whereNumber(['obligation', 'attempt'])->name('provider.commissions.attempt');
    foreach (['success', 'failure'] as $result) {
        Route::post('/provider/commissions/{obligation}/attempts/{attempt}/simulate-'.$result, [CommissionController::class, 'verify'])->whereNumber(['obligation', 'attempt'])->defaults('commissionResult', $result)->middleware('throttle:provider-commission')->name('provider.commissions.simulate-'.$result);
    }

    Route::get('/provider/earnings', [EarningsController::class, 'index'])->name('provider.earnings.index');
    Route::get('/provider/earnings/{payment}', [EarningsController::class, 'show'])->whereNumber('payment')->name('provider.earnings.show');
    Route::get('/provider/payouts', [ProviderPayoutController::class, 'index'])->name('provider.payouts.index');
    Route::get('/provider/payouts/{payout}', [ProviderPayoutController::class, 'show'])->whereNumber('payout')->name('provider.payouts.show');
});

Route::middleware(['auth', 'role:member'])->group(function () {
    Route::post('/payments/{payment}/cash-confirmation', [CashController::class, 'acknowledge'])->whereNumber('payment')->middleware('throttle:financial-cash')->name('payments.cash-confirmation');
    Route::post('/refunds/{refund}/cash-confirmation', [CashController::class, 'refund'])->whereNumber('refund')->middleware('throttle:financial-cash')->name('refunds.cash-confirmation');
    Route::get('/disputes', [DisputeController::class, 'index'])->name('disputes.index');
    Route::get('/disputes/create', [DisputeController::class, 'create'])->name('disputes.create');
    Route::post('/disputes', [DisputeController::class, 'store'])->middleware('throttle:5,60')->name('disputes.store');
    Route::get('/disputes/{dispute}', [DisputeController::class, 'show'])->whereNumber('dispute')->name('disputes.show');
    Route::post('/disputes/{dispute}/responses', [DisputeResponseController::class, 'store'])->whereNumber('dispute')->middleware('throttle:20,60')->name('disputes.responses.store');
    Route::post('/disputes/{dispute}/evidence', [DisputeEvidenceController::class, 'store'])->whereNumber('dispute')->middleware('throttle:10,60')->name('disputes.evidence.store');
});
Route::get('/disputes/{dispute}/evidence/{evidence}', [DisputeEvidenceController::class, 'show'])->middleware('auth')->whereNumber(['dispute', 'evidence'])->name('disputes.evidence.show');

Route::middleware(['auth', 'role:provider'])->group(function () {
    Route::get('/provider/verification', [ProviderVerificationController::class, 'index'])->name('provider.verification.index');
    Route::post('/provider/verification', [ProviderVerificationController::class, 'store'])->middleware('throttle:5,60')->name('provider.verification.store');
});
Route::middleware('auth')->group(function () {
    Route::get('/verification/{verification}/evidence', [ProviderVerificationController::class, 'evidence'])->whereNumber('verification')->name('verification.evidence');
    Route::get('/reports', [ReportController::class, 'index'])->middleware('role:member')->name('reports.index');
    Route::get('/reports/create', [ReportController::class, 'create'])->middleware('role:member')->name('reports.create');
    Route::post('/reports', [ReportController::class, 'store'])->middleware(['role:member', 'throttle:5,60'])->name('reports.store');
});

// Public catalog and profile images.
Route::get('/services', [CatalogController::class, 'index'])->name('services.index');
Route::get('/services/details', [CatalogController::class, 'show'])->name('services.show');
Route::get('/profile-photos/{filename}', [ProfileController::class, 'photo'])->name('profile.photo');
Route::get('/providers/{provider}/reviews', [ReviewController::class, 'index'])->whereNumber('provider')->name('provider.reviews');
Route::get('/customer/service-details.php', fn (Request $request) => redirect()->route('services.show', $request->query(), 301));
Route::get('/customer/profile.php', fn () => redirect()->route('profile.edit', [], 301));

// Customer workspace and owner-scoped task selection.
Route::middleware(['auth', 'role:customer'])->group(function () {
    Route::get('/customer/assignments/{assignment}', [CustomerAssignmentController::class, 'show'])->whereNumber('assignment')->name('customer.assignments.show');
    Route::get('/customer/bidding-posts/{post}/bids', [BidAcceptanceController::class, 'index'])->whereNumber('post')->name('customer.bids.index');
    Route::get('/customer/bidding-posts/{post}/bids/{bid}/confirm', [BidAcceptanceController::class, 'confirm'])->whereNumber(['post', 'bid'])->name('customer.bids.confirm');
    Route::post('/customer/bidding-posts/{post}/bids/{bid}/accept', [BidAcceptanceController::class, 'accept'])->whereNumber(['post', 'bid'])->name('customer.bids.accept');
    Route::get('/customer/bidding-posts/{post}/selection', [BidAcceptanceController::class, 'show'])->whereNumber('post')->name('customer.bids.selection');
    Route::get('/customer/assignments/{assignment}/review', [ReviewController::class, 'create'])->whereNumber('assignment')->name('reviews.create');
    Route::post('/customer/assignments/{assignment}/review', [ReviewController::class, 'store'])->whereNumber('assignment')->name('reviews.store');
    Route::get('/customer/dashboard', DashboardController::class)->name('dashboard');
    Route::get('/customer/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::post('/customer/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::get('/customer/bidding-posts', [BiddingPostController::class, 'index'])->name('bidding-posts.index');
    Route::post('/customer/bidding-posts', [BiddingPostController::class, 'store'])->name('bidding-posts.store');
    Route::get('/customer/bidding-posts/{post}', [BiddingPostController::class, 'show'])->whereNumber('post')->name('bidding-posts.show');
    Route::get('/customer/providers', ProviderMatchingController::class)->name('customer.providers.index');
    Route::post('/customer/provider-invitations', [InvitationController::class, 'invite'])->middleware('throttle:10,1')->name('customer.invitations.store');
    Route::patch('/customer/provider-invitations/{invitation}/cancel', [InvitationController::class, 'cancel'])->whereNumber('invitation')->name('customer.invitations.cancel');
    Route::get('/customer/bookings/create', [BookingController::class, 'create'])->name('bookings.create');
    Route::get('/customer/bookings', [BookingController::class, 'index'])->name('bookings.index');
    Route::post('/customer/bookings', [BookingController::class, 'store'])->name('bookings.store');
    Route::get('/customer/bookings/{booking}', [BookingController::class, 'show'])->name('bookings.show');
});
Route::middleware(['auth', 'role:provider'])->group(function () {
    Route::get('/provider/assignments', [ProviderAssignmentController::class, 'index'])->name('provider.assignments.index');
    Route::get('/provider/assignments/{assignment}', [ProviderAssignmentController::class, 'show'])->whereNumber('assignment')->name('provider.assignments.show');
    Route::post('/provider/assignments/{assignment}/acknowledge', [ProviderAssignmentController::class, 'acknowledge'])->whereNumber('assignment')->name('provider.assignments.acknowledge');
    Route::get('/provider/dashboard', ProviderDashboardController::class)->name('provider.dashboard');
    Route::get('/provider/profile', [ProviderProfileController::class, 'edit'])->name('provider.profile.edit');
    Route::get('/provider/availability', [ScheduleController::class, 'edit'])->name('provider.availability.edit');
    Route::put('/provider/availability', [ScheduleController::class, 'update'])->middleware('throttle:10,1')->name('provider.availability.update');
    Route::put('/provider/profile', [ProviderProfileController::class, 'update'])->name('provider.profile.update');
    Route::get('/provider/nearby-requests', NearbyRequestController::class)->name('provider.nearby.index');
    Route::get('/provider/invitations', [InvitationController::class, 'index'])->name('provider.invitations.index');
    Route::patch('/provider/invitations/{invitation}/accept', [InvitationController::class, 'accept'])->whereNumber('invitation')->name('provider.invitations.accept');
    Route::patch('/provider/invitations/{invitation}/decline', [InvitationController::class, 'decline'])->whereNumber('invitation')->name('provider.invitations.decline');
    Route::get('/provider/tasks', [TaskDiscoveryController::class, 'index'])->name('provider.tasks.index');
    Route::get('/provider/tasks/{post}', [TaskDiscoveryController::class, 'show'])->whereNumber('post')->name('provider.tasks.show');
    Route::get('/provider/bids', BidHistoryController::class)->name('provider.bids.index');
    Route::get('/provider/tasks/{post}/bid', [ProviderBidController::class, 'create'])->whereNumber('post')->name('provider.bids.create');
    Route::post('/provider/tasks/{post}/bids', [ProviderBidController::class, 'store'])->whereNumber('post')->name('provider.bids.store');
    Route::get('/provider/bids/{bid}', [ProviderBidController::class, 'show'])->whereNumber('bid')->name('provider.bids.show');
    Route::patch('/provider/bids/{bid}/withdraw', [ProviderBidController::class, 'withdraw'])->whereNumber('bid')->name('provider.bids.withdraw');
});
Route::middleware(['auth', 'admin'])->prefix('admin')->group(function () {
    Route::get('/commissions', [CommissionManagementController::class, 'index'])->name('admin.commissions.index');
    Route::get('/commissions/{obligation}', [CommissionManagementController::class, 'show'])->whereNumber('obligation')->name('admin.commissions.show');
    Route::get('/commission-wallet', [CommissionManagementController::class, 'wallet'])->name('admin.commission-wallet');
    Route::get('/unsettled-assignments', [CommissionManagementController::class, 'index'])->name('admin.unsettled-assignments');

    foreach (['minipay', 'minipay/offers', 'commission', 'cash-payments', 'commission-settlements'] as $section) {
        Route::get('/'.$section, [AdminFinanceController::class, 'index'])->defaults('financeSection', $section)->name('admin.finance.'.str_replace('/', '.', $section));
    }
    Route::patch('/commission', [AdminFinanceController::class, 'commission'])->name('admin.commission.update');
    Route::post('/minipay/offers', [AdminFinanceController::class, 'offer'])->defaults('offerAction', 'create')->name('admin.offers.store');
    Route::patch('/minipay/offers/{offer}', [AdminFinanceController::class, 'offer'])->whereNumber('offer')->defaults('offerAction', 'update')->name('admin.offers.update');
    foreach (['activate', 'deactivate'] as $action) {
        Route::post('/minipay/offers/{offer}/'.$action, [AdminFinanceController::class, 'offer'])->whereNumber('offer')->defaults('offerAction', $action)->name('admin.offers.'.$action);
    }
    Route::post('/cash-payments/{payment}/reconcile', [AdminFinanceController::class, 'reconcile'])->whereNumber('payment')->name('admin.cash.reconcile');
    Route::post('/refunds/{refund}/cash-reconcile', [AdminFinanceController::class, 'reconcileRefund'])->whereNumber('refund')->name('admin.cash.refund-reconcile');
    Route::post('/commission-settlements/{payment}', [AdminFinanceController::class, 'settle'])->whereNumber('payment')->name('admin.commission.settle');
    Route::get('/payments', [AdminPaymentController::class, 'index'])->name('admin.payments.index');
    Route::get('/payments/{payment}', [AdminPaymentController::class, 'show'])->whereNumber('payment')->name('admin.payments.show');
    Route::get('/refunds', [AdminRefundController::class, 'index'])->name('admin.refunds.index');
    Route::get('/refunds/{refund}', [AdminRefundController::class, 'show'])->whereNumber('refund')->name('admin.refunds.show');
    foreach (['review', 'approve', 'reject', 'process'] as $action) {
        Route::post('/refunds/{refund}/'.$action, [AdminRefundController::class, 'update'])->whereNumber('refund')->defaults('refundAction', $action)->name('admin.refunds.'.$action);
    }
    Route::get('/payouts', [AdminPayoutController::class, 'index'])->name('admin.payouts.index');
    Route::get('/payouts/{payout}', [AdminPayoutController::class, 'show'])->whereNumber('payout')->name('admin.payouts.show');
    Route::post('/payouts/{payout}/process', [AdminPayoutController::class, 'process'])->whereNumber('payout')->name('admin.payouts.process');
    Route::get('/financial-analytics', [AdminFinancialController::class, 'index'])->name('admin.financial-analytics.index');
    Route::get('/disputes', [AdminDisputeController::class, 'index'])->name('admin.disputes.index');
    Route::get('/disputes/{dispute}', [AdminDisputeController::class, 'show'])->whereNumber('dispute')->name('admin.disputes.show');
    foreach (['review', 'request-response', 'decision-pending', 'resolve', 'dismiss', 'escalate', 'note'] as $action) {
        Route::post('/disputes/{dispute}/'.$action, [AdminDisputeController::class, 'update'])->whereNumber('dispute')->defaults('caseAction', $action)->name('admin.disputes.'.$action);
    }
    Route::get('/', [AdminDashboardController::class, 'index'])->name('admin.home');
    // Keep the earlier named URL as a protected entry alias for existing links.
    Route::get('/dashboard', [AdminDashboardController::class, 'index'])->name('admin.dashboard');
    foreach (['customers' => 'customer', 'providers' => 'provider'] as $segment => $role) {
        foreach (['suspend', 'reactivate'] as $action) {
            Route::patch('/'.$segment.'/{user}/'.$action, [AdminAccountController::class, 'update'])->whereNumber('user')->defaults('accountRole', $role)->defaults('accountAction', $action)->name('admin.'.$segment.'.'.$action);
        }
        Route::get('/'.$segment, [AdminUserController::class, 'index'])->defaults('accountRole', $role)->name('admin.'.$segment.'.index');
        Route::get('/'.$segment.'/{user}', [AdminUserController::class, 'show'])->whereNumber('user')->defaults('accountRole', $role)->name('admin.'.$segment.'.show');
    }
    Route::get('/bookings', [AdminBookingController::class, 'index'])->name('admin.bookings.index');
    Route::get('/bookings/{booking}', [AdminBookingController::class, 'show'])->whereNumber('booking')->name('admin.bookings.show');
    Route::get('/tasks', [AdminTaskController::class, 'index'])->name('admin.tasks.index');
    Route::get('/tasks/{post}', [AdminTaskController::class, 'show'])->whereNumber('post')->name('admin.tasks.show');
    Route::get('/bids', [AdminBidController::class, 'index'])->name('admin.bids.index');
    Route::get('/assignments', [AdminAssignmentController::class, 'index'])->name('admin.assignments.index');
    Route::get('/assignments/{assignment}', [AdminAssignmentController::class, 'show'])->whereNumber('assignment')->name('admin.assignments.show');
    Route::get('/analytics', [AdminAnalyticsController::class, 'index'])->name('admin.analytics.index');
    Route::get('/audit', [AdminAuditController::class, 'index'])->name('admin.audit.index');
    Route::get('/verification', [AdminVerificationController::class, 'index'])->name('admin.verification.index');
    Route::get('/verification/{verification}', [AdminVerificationController::class, 'show'])->whereNumber('verification')->name('admin.verification.show');
    foreach (['approve', 'reject'] as $action) {
        Route::post('/verification/{verification}/'.$action, [AdminVerificationController::class, 'review'])->whereNumber('verification')->defaults('reviewAction', $action)->name('admin.verification.'.$action);
    }
    foreach (['hide', 'restore'] as $action) {
        Route::post('/tasks/{post}/'.$action, [AdminModerationController::class, 'update'])->whereNumber('post')->defaults('moderationAction', $action)->name('admin.tasks.'.$action);
    }
    Route::get('/reports', [AdminReportController::class, 'index'])->name('admin.reports.index');
    Route::get('/reports/{report}', [AdminReportController::class, 'show'])->whereNumber('report')->name('admin.reports.show');
    foreach (['review', 'resolve', 'dismiss'] as $action) {
        Route::post('/reports/{report}/'.$action, [AdminReportController::class, 'update'])->whereNumber('report')->defaults('reportAction', $action)->name('admin.reports.'.$action);
    }
});
