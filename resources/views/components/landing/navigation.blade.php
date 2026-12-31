<header class="site-header" data-header>
    <nav class="navbar" aria-label="Main navigation">
        <a class="brand" href="{{ route('home') }}" aria-label="MiniMates home"><span class="brand-monogram" aria-hidden="true">m.</span>minimates<span class="brand-period">*</span></a>
        <button class="menu-toggle" type="button" aria-controls="primary-menu" aria-expanded="false" hidden>Menu</button>
        <div class="nav-menu" id="primary-menu">
            <div class="nav-links"><a href="#collection">Services</a><a href="#how-it-works">How it works</a><a href="#overview">About us</a></div>
            <div class="nav-actions">
                @auth
                    <a href="{{ App\Features\Auth\AccountDestination::url(auth()->user()) }}">Your dashboard</a>
                    <form method="POST" action="{{ route('logout') }}">@csrf<button class="nav-login" type="submit">Log out</button></form>
                @else
                    <details class="role-login">
                        <summary>Login as Role</summary>
                        <div class="role-login-options">
                            <a href="{{ route('login', ['role' => 'customer']) }}">Customer Login</a>
                            <a href="{{ route('login', ['role' => 'provider']) }}">Provider Login</a>
                        </div>
                    </details>
                    <a class="nav-login" href="{{ route('register') }}">Get started <span aria-hidden="true">+</span></a>
                @endauth
            </div>
        </div>
    </nav>
</header>
