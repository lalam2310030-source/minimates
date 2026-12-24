{{-- Feature: Customer navigation.
How it works: Renders feature links and logout with an expandable keyboard-accessible mobile menu. --}}
<aside class="customer-sidebar" aria-label="Workspace navigation">
    <div class="sidebar-brand">{!! mmBrand() !!}</div>
    <button class="menu-toggle workspace-menu-toggle" type="button" aria-expanded="false" aria-controls="workspace-menu" data-menu-toggle>Menu</button>
    <span class="sidebar-label">Your everyday</span>
    <nav class="sidebar-nav" id="workspace-menu" aria-label="Customer navigation">
        @foreach(['dashboard' => ['dashboard', 'Dashboard'], 'services' => ['services.index', 'Explore services'], 'bookings' => ['bookings.index', 'My Bookings'], 'bidding-posts' => ['bidding-posts.index', 'My bidding posts'], 'profile' => ['profile.edit', 'Edit profile'], 'reports' => ['reports.index', 'My reports'], 'disputes' => ['disputes.index', 'My Disputes'], 'payments' => ['payments.index', 'Payment history'], 'notifications' => ['notifications.index', 'Notifications']] as $key => [$routeName, $label])
            <a class="sidebar-link {{ ($activePage ?? '') === $key ? 'is-active' : '' }}" href="{{ route($routeName) }}" @if(($activePage ?? '') === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
        <a class="sidebar-link" href="{{ route('home') }}">Back to home</a>
        @auth
            <form method="post" action="{{ route('logout') }}">@csrf<button type="submit" class="sidebar-link sidebar-logout">Log out</button></form>
        @else
            <a class="sidebar-link sidebar-logout" href="{{ route('login') }}">Log in to your account</a>
        @endauth
    </nav>
    <div class="sidebar-help"><strong>Not sure where<br>to start?</strong><p>Explore services and keep your requests in view.</p><a class="button button-outline button-small" href="{{ route('dashboard') }}#dashboard-guide">Dashboard guide</a></div>
</aside>
