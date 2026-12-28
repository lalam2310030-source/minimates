{{-- Feature: Customer dashboard.
How it works: Displays owned booking totals/history, status filtering and catalog suggestions. --}}
@section('dashboard-theme', 'dashboard-workspace')
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Your MiniMates customer dashboard.">
    <title>Dashboard | MiniMates</title>
    @include('components.assets', ['feature' => 'dashboard', 'workspaceTheme' => true])
</head>

<body class="customer-page dashboard-workspace">
    <a class="skip-link" href="#main">Skip to content</a>
    <div class="customer-shell">
        @include('components.sidebar')
        <button class="dashboard-nav-backdrop" type="button" aria-label="Close navigation" data-dashboard-backdrop></button>
        <main class="customer-main" id="main">
            @include('components.header')

            <div class="dashboard-content">
                <section class="welcome-row dashboard-welcome">
                    <div>
<span class="eyebrow">YOUR PERSONAL WORKSPACE</span>
<h1>Welcome back, <?= mmEscape($customerFirstName) ?>
</h1>
<p>Explore home services and keep your recorded bookings in view.</p>
</div>
                    <div class="dashboard-date"><?= mmIcon('calendar') ?>
<span><?= mmEscape($today) ?>
</span>
</div>
                </section>

                <section class="dashboard-start" aria-labelledby="next-action-title">
                    <div class="next-action-copy">
                        <span class="start-label"><?= mmIcon('cleaning') ?> YOUR NEXT STEP</span>
                        <h2 id="next-action-title"><?= mmEscape($nextTitle) ?>
</h2>
                        <p><?= mmEscape($nextCopy) ?>
</p>
                        <div class="next-action-buttons">
                            <a class="button button-primary" href="{{ $hasPending ? '#my-bookings' : route('services.index') }}">
<span class="button-icon"><?= mmIcon($hasPending ? 'calendar' : 'search') ?>
</span><?= $hasPending ? 'Review recent bookings' : 'Explore service catalog' ?>
</a>
                            <a class="button button-outline" href="{{ $hasPending ? route('services.index') : '#my-bookings' }}"><?= $hasPending ? 'Explore service catalog' : 'View recent bookings' ?>
</a>
                        </div>
                    </div>
                    <aside class="workspace-availability" aria-label="Platform availability">
                        <span class="availability-icon"><?= mmIcon('home') ?>
</span>
                        <strong>A request is the first step</strong>
                        <p>Choose a sample service and submit a pending booking request. Provider confirmation, availability checks and payments are not available.</p>
                        <a class="text-link" href="#dashboard-guide">See how to get started</a>
                    </aside>
                </section>

                <section class="dashboard-section dashboard-guide" id="dashboard-guide" tabindex="-1" aria-labelledby="guide-title">
                    <div class="dashboard-section-heading">
<div>
<h2 id="guide-title">Find your way in three simple steps</h2>
<p>Start with a service, understand the details, then check your recorded activity.</p>
</div>
<span class="guide-caption">YOUR DASHBOARD AT A GLANCE</span>
</div>
                    <ol class="dashboard-guide-steps">
                        <li>
<span class="guide-step-number">1</span>
<div>
<h3>Find the right service</h3>
<p>Search by name or choose a category. Narrow the list by starting price.</p>
<a href="{{ route('services.index') }}">Browse the catalog</a>
</div>
</li>
                        <li>
<span class="guide-step-number">2</span>
<div>
<h3>Review before you decide</h3>
<p>Open View details to see the sample price, service description, and availability.</p>
<a href="{{ route('services.show') }}?service=home-cleaning">See an example listing</a>
</div>
</li>
                        <li>
<span class="guide-step-number">3</span>
<div>
<h3>Keep track of activity</h3>
<p>Check your recent booking records and what each status means.</p>
<a href="#my-bookings">View recent bookings</a>
</div>
</li>
                    </ol>
                </section>

                <section class="dashboard-section" aria-labelledby="stats-title">
                    <div class="dashboard-section-heading">
<div>
<h2 id="stats-title">Your activity</h2>
<p>All-time totals from your account records.</p>
</div>
<a class="text-link" href="#my-bookings">Jump to recent bookings</a>
</div>
                    <div class="stats-grid">
                        <article class="stat-card">
<span class="stat-icon stat-blue" aria-hidden="true"><?= mmIcon('calendar') ?>
</span>
<span class="stat-label">Total bookings</span>
<strong><?= (int) $stats['total'] ?>
</strong>
<span class="stat-note">All-time requests</span>
</article>
                        <article class="stat-card">
<span class="stat-icon stat-green" aria-hidden="true"><?= mmIcon('check') ?>
</span>
<span class="stat-label">Completed</span>
<strong><?= (int) $stats['completed'] ?>
</strong>
<span class="stat-note">Services completed</span>
</article>
                        <article class="stat-card">
<span class="stat-icon stat-yellow" aria-hidden="true"><?= mmIcon('clock') ?>
</span>
<span class="stat-label">Pending</span>
<strong><?= (int) $stats['pending'] ?>
</strong>
<span class="stat-note">Unconfirmed requests</span>
</article>
                        <article class="stat-card">
<span class="stat-icon stat-red" aria-hidden="true"><?= mmIcon('close') ?>
</span>
<span class="stat-label">Cancelled</span>
<strong><?= (int) $stats['cancelled'] ?>
</strong>
<span class="stat-note">Cancelled requests</span>
</article>
                    </div>
                </section>

                <section class="dashboard-search-panel">
                    <div>
<span class="eyebrow eyebrow-light">YOUR HOME, A LITTLE EASIER</span>
<h2>What service do you need today?</h2>
<p>Search the sample catalog, then open View details to learn more.</p>
</div>
                    <form class="dashboard-search" action="{{ route('services.index') }}" method="get">
                        <label class="input-shell">
<svg width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true">
<circle cx="10.8" cy="10.8" r="6.8" stroke="currentColor" stroke-width="1.8"/>
<path d="m16 16 4.2 4.2" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>
</svg>
<input type="search" name="q" placeholder="Try “AC repair” or “home cleaning”" aria-label="Search services">
</label>
                        <button class="button button-primary" type="submit">Search</button>
                    </form>
                </section>

                <section class="dashboard-section booking-section" id="my-bookings" tabindex="-1" aria-labelledby="bookings-title">
                    <div class="dashboard-section-heading">
<div>
<h2 id="bookings-title">Recent bookings</h2>
<p id="booking-scope">Your five most recent records. Status filters apply to this list only.</p>
<a class="text-link" href="{{ route('bookings.index') }}">View all My Bookings</a>
</div>
                    <?php if ($recentBookings): ?>
<label class="booking-filter-label" for="booking-status-filter">Show status<select id="booking-status-filter" aria-describedby="booking-scope">
<option value="all">All statuses</option>
<option value="pending">Pending</option>
<option value="completed">Completed</option>
<option value="cancelled">Cancelled</option>
</select>
</label><?php endif; ?>
</div>
                    <div class="table-wrap">
                        <table class="booking-table">
<caption class="sr-only">Your five most recent booking records</caption>
                            <thead>
<tr>
<th>Booking ID</th>
<th>Service name</th>
<th>Provider</th>
<th>Date</th>
<th>Amount</th>
<th>Status</th>
</tr>
</thead>
                            <tbody>
                                <?php if (!$recentBookings): ?>
                                    <tr>
<td colspan="6">
<div class="empty-state empty-state-inline"><?= mmIcon('calendar') ?>
<h3>Your booking activity will appear here</h3>
<p>You haven't requested any services yet. Explore the sample catalog to choose a service and request a booking.</p>
<a class="button button-outline button-small" href="{{ route('services.index') }}">
<span class="button-icon"><?php echo mmIcon('search'); ?>
</span>Explore services</a>
</div>
</td>
</tr>
                                <?php else: ?>
                                    <?php foreach ($recentBookings as $booking): ?>
                                        <?php
                                            $status = $booking['status'];
                                            $badgeClass = match ($status) {
                                                'completed' => 'status-complete',
                                                'pending' => 'status-pending',
                                                'cancelled' => 'status-cancelled',
                                                default => 'status-pending'
                                            };
                                        ?>
                                        <tr data-booking-status="<?= mmEscape($status) ?>">
                                            <td class="booking-id"><a class="text-link" href="{{ route('bookings.show', $booking['id']) }}" aria-label="View booking #MM-{{ $booking['id'] }}">#MM-{{ $booking['id'] }}</a>
</td>
                                            <td><?= mmEscape($booking['service_name']) ?>
</td>
                                            <td><?= mmEscape($booking['provider_name']) ?>
</td>
                                            <td><?= mmEscape(date('M j, Y', strtotime($booking['booking_date']))) ?>
</td>
                                            <td>৳<?= number_format((float) $booking['amount'], 2) ?>
</td>
                                            <td>
<span class="status-badge <?= mmEscape($badgeClass) ?>"><?= mmEscape(ucfirst($status)) ?>
</span>
</td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php if ($recentBookings): ?>
                    <p class="booking-filter-result" id="booking-filter-result" role="status" aria-live="polite" data-total="<?= count($recentBookings) ?>">Showing <?= count($recentBookings) ?> recent <?= count($recentBookings) === 1 ? 'record' : 'records' ?>
</p>
                    <div class="booking-filter-empty" hidden>
<h3>No recent records with this status</h3>
<p>Try another status or return to all recent records.</p>
<button class="button button-outline button-small" type="button" data-reset-booking-filter>Show all statuses</button>
</div>
                    <?php endif; ?>
                    <details class="booking-status-guide">
<summary>What do the booking statuses mean?</summary>
<dl>
<div>
<dt>
<span class="status-badge status-pending">Pending</span>
</dt>
<dd>An unconfirmed request, or a historical record not marked completed or cancelled.</dd>
</div>
<div>
<dt>
<span class="status-badge status-complete">Completed</span>
</dt>
<dd>A service recorded as completed in your account.</dd>
</div>
<div>
<dt>
<span class="status-badge status-cancelled">Cancelled</span>
</dt>
<dd>A booking recorded as cancelled rather than completed.</dd>
</div>
</dl>
<p>This dashboard displays saved records. It does not provide live provider updates.</p>
</details>
                </section>

                <section class="dashboard-section" aria-labelledby="category-title">
                    <div class="dashboard-section-heading">
<div>
<h2 id="category-title">Browse by category</h2>
<p>Find the right kind of help for your home.</p>
</div>
<a class="text-link" href="{{ route('services.index') }}">All categories </a>
</div>
                    <div class="dashboard-categories">
                        <?php foreach ($categories as $key => $label): ?>
<a href="{{ route('services.index') }}?category=<?= mmEscape($key) ?>">
<span class="category-icon"><?= mmIcon($key) ?>
</span>
<strong><?= mmEscape($label) ?>
</strong>
</a><?php endforeach; ?>
                    </div>
                </section>

                <section class="dashboard-section" aria-labelledby="recommended-title">
                    <div class="dashboard-section-heading">
<div>
<span class="eyebrow">A LITTLE INSPIRATION</span>
<h2 id="recommended-title">Find your next starting point</h2>
<p>Explore the sample catalog and request a booking with your preferred date.</p>
</div>
<a class="button button-outline button-small" href="{{ route('services.index') }}">
<span class="button-icon"><?php echo mmIcon('search'); ?>
</span>Explore services</a>
</div>
                    <div class="mini-service-grid"><?php foreach (array_slice($services, 0, 3) as $service) mmServiceCard($service); ?>
</div>
                </section>


<section class="dashboard-section" aria-labelledby="customer-assignments-title"><div class="dashboard-section-heading"><h2 id="customer-assignments-title">Task assignments</h2></div>
    @forelse($recentAssignments as $assignment)<article class="dashboard-assignment"><h3>{{ $assignment->post->title }}</h3><p>{{ $assignment->provider->name }} &middot; BDT {{ number_format($assignment->acceptedBid->amount, 2) }}</p><p>{{ $assignment->state_label }}</p>@include('features.provider-commission.assignment-status')<a class="button button-outline" href="{{ route('customer.assignments.show', $assignment->id) }}">View Assignment Details</a><a class="button button-outline" href="{{ route('customer.task-progress.show', $assignment->id) }}">Task Progress</a></article>
    @empty<p>No task assignments yet. Your selected providers will appear here.</p>@endforelse
</section>

                @include('features.disputes.recent')
<section class="dashboard-section"><h2>Simulated payment history</h2><p><a href="{{ route('payments.index') }}">Review payments and refund status</a>. Simulation Only: no real funds move.</p></section>
<footer class="customer-footer">
<span>&copy; <?= date('Y') ?> MiniMates</span>
<span>Everyday Services, Made Easier.</span>
</footer>
            </div>
        </main>
    </div>
</body>

</html>
