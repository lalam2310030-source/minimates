{{-- Feature: Customer workspace header.
How it works: Displays the active page label and the signed-in identity or account actions. --}}
<header class="customer-topbar">
    <div class="topbar-leading"><div class="topbar-crumb"><span>MiniMates</span><span aria-hidden="true">/</span><strong>{{ $pageLabel ?? 'Workspace' }}</strong></div></div>
    <div class="topbar-actions">
        @auth
            <a class="notifications-header-link" href="{{ route('notifications.index') }}" aria-label="Notifications, {{ auth()->user()->unreadNotifications()->count() }} unread">Notifications @if(auth()->user()->unreadNotifications()->count() > 0)<span class="notifications-header-badge">{{ auth()->user()->unreadNotifications()->count() }}</span>@endif</a>
            <a class="customer-profile" href="{{ auth()->user()->account_type === 'customer' ? route('profile.edit') : route('provider.profile.edit') }}" aria-label="Edit your profile">
                <span class="customer-avatar">
                    @if(auth()->user()->photo_url)<img src="{{ auth()->user()->photo_url }}" alt="" width="44" height="44">
                    @else {{ collect(explode(' ', auth()->user()->name))->take(2)->map(fn($word) => mb_strtoupper(mb_substr($word, 0, 1)))->implode('') }} @endif
                </span>
                <span><strong>{{ auth()->user()->name }}</strong><small>{{ ucfirst(auth()->user()->account_type) }}</small></span>
            </a>
        @else
            <a class="button button-outline button-small" href="{{ route('login') }}">Log in</a>
            <a class="button button-primary button-small" href="{{ route('register') }}">Get started</a>
        @endauth
    </div>
</header>
