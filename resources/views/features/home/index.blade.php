{{-- Feature: Home presentation.
How it works: Renders configured cinematic sections and links to working catalog, request and account routes. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Thoughtful care for your home, your car and your everyday. Explore MiniMates services and create your own service request.">
    <title>MiniMates | Thoughtful care. Everyday living.</title>
    @include('components.assets', ['feature' => 'home'])
</head>
<body class="landing-page cinematic-page">
<a class="skip-link" href="#main">Skip to content</a>
<header class="site-header cinematic-header" data-cinematic-header>
    <div class="scroll-progress" aria-hidden="true" data-scroll-progress>
</div>
    <nav class="navbar container" aria-label="Main navigation">
        <a class="cinematic-brand" href="{{ route('home') }}" aria-label="MiniMates home">
<span class="brand-monogram" aria-hidden="true">M</span>
<span>{{ $design['brand'] }}</span>
</a>
        <button class="menu-toggle" type="button" aria-expanded="false" aria-controls="primary-menu" data-menu-toggle>Menu</button>
        <div class="nav-menu" id="primary-menu">
            <div class="nav-links">
<a class="nav-link" href="#overview">Our approach</a>
<a class="nav-link" href="#collection">Services</a>
<a class="nav-link" href="#lifestyle">Everyday care</a>
<a class="nav-link" href="#your-place">Your request</a>
<a class="nav-link" href="#begin">Get started</a>
</div>
            <div class="nav-actions">
@auth
<a class="nav-link account-link" href="{{ App\Features\Auth\AccountDestination::url(auth()->user()) }}">Your account</a>
<form method="POST" action="{{ route('logout') }}">@csrf<button class="button button-outline button-small" type="submit">Log out</button></form>
@else
<a class="nav-link account-link" href="{{ route('login') }}">Your account</a>
<a class="nav-link" href="{{ route('register') }}">Register</a>
@endauth
<a class="button button-outline button-small" href="{{ route('bidding-posts.index') }}">Make a request</a>
</div>
        </div>
    </nav>
</header>
<main id="main">
    <section class="cinematic-sequence" data-cinematic-sequence aria-labelledby="hero-title">
        <div class="cinematic-stage">
            <img class="cinematic-image" src="{{ asset('assets/images/'.$design['hero']['image']) }}" alt="{{ $design['hero']['alt'] }}" width="2200" height="1467" fetchpriority="high" data-cinematic-image>
            <div class="cinematic-shade">
</div>
            <div class="container cinematic-hero-content" data-hero-copy>
<span class="eyebrow">{{ $design['hero']['eyebrow'] }}</span>
<h1 id="hero-title">{{ $design['hero']['title'] }}</h1>
<p>{{ $design['hero']['description'] }}</p>
<div class="hero-actions">
<a class="button button-primary" href="#collection">{{ $design['hero']['primary'] }}</a>
<a class="button button-outline" href="{{ route('bidding-posts.index') }}">{{ $design['hero']['secondary'] }}</a>
</div>
<div class="hero-facts">
<span>Home care</span>
<span>Car care</span>
<span>Your everyday</span>
</div>
</div>
            <div class="container cinematic-statement" data-hero-statement aria-hidden="true">
<p>@foreach($design['hero']['statement'] as $line){{ $line }}@unless($loop->last)<br>@endunless @endforeach</p>
</div>
            <a class="scroll-cue" href="#overview">Scroll to explore <span aria-hidden="true">&darr;</span>
</a>
        </div>
    </section>

    <section class="cin-section container cinematic-overview" id="overview" aria-labelledby="overview-title">
        <div data-reveal>
<span class="eyebrow">{{ $design['overview']['eyebrow'] }}</span>
<h2 id="overview-title">@foreach($design['overview']['title'] as $line){{ $line }}<br>@endforeach</h2>
<p class="section-intro">{{ $design['overview']['description'] }}</p>
<div class="overview-details">@foreach($design['overview']['details'] as $item)<div>
<h3>{{ $item['title'] }}</h3>
<p>{{ $item['copy'] }}</p>
</div>@endforeach</div>
</div>
        <figure class="cinematic-portrait" data-reveal>
<img src="{{ asset('assets/images/'.$design['overview']['image']) }}" alt="{{ $design['overview']['alt'] }}" width="1000" height="1300" loading="lazy">
<figcaption>Light. Space. Everyday possibilities.</figcaption>
</figure>
    </section>

    <div class="container">
<div class="cinematic-values" data-reveal>
<div>
<span class="eyebrow">A place to begin</span>
<h3>Explore.</h3>
<p>Find a service that fits your task.</p>
</div>
<div>
<span class="eyebrow">In your own words</span>
<h3>Describe.</h3>
<p>Save the details of what you need.</p>
</div>
<div>
<span class="eyebrow">All together</span>
<h3>Keep track.</h3>
<p>Manage your requests in your workspace.</p>
</div>
</div>
</div>

    <section class="cin-section container cinematic-collection" id="collection" aria-labelledby="collection-title">
        <div class="cin-section-heading" data-reveal>
<div>
<span class="eyebrow">{{ $design['services']['eyebrow'] }}</span>
<h2 id="collection-title">@foreach($design['services']['title'] as $line){{ $line }}<br>@endforeach</h2>
</div>
<p>{{ $design['services']['description'] }}</p>
</div>
        @foreach($design['services']['features'] as $feature)
            @php($service = collect($services)->firstWhere('id', $feature['id']))
            <article class="cinematic-feature {{ $loop->even ? 'is-reversed' : '' }}" data-reveal>
<a class="feature-photo" href="{{ route('services.show', ['service' => $service['id']]) }}">
<img src="{{ asset('assets/images/'.$feature['image']) }}" alt="{{ $service['name'] }}" width="1000" height="760" loading="lazy">
<span>{{ $feature['label'] }}</span>
</a>
<div class="feature-copy">
<span class="eyebrow">{{ $service['category_label'] }}</span>
<h3>{{ $feature['title'] }}</h3>
<p>{{ $feature['description'] }}</p>
<div class="feature-specs">
<span>
<strong>BDT {{ number_format($service['price']) }}</strong>
<small>Sample starting price</small>
</span>
<span>
<strong>{{ $service['category_label'] }}</strong>
<small>Service category</small>
</span>
</div>
<a class="button button-primary" href="{{ route('services.show', ['service' => $service['id']]) }}">Explore this service</a>
</div>
</article>
        @endforeach
        <div class="collection-bottom">
<p>Sample listings. Booking requests remain unconfirmed.</p>
<a class="text-link" href="{{ route('services.index') }}">View the full catalog</a>
</div>
    </section>

    <section class="cin-section cinematic-lifestyle" id="lifestyle" aria-labelledby="lifestyle-title">
        <div class="container">
<div class="cin-section-heading">
<div>
<span class="eyebrow">{{ $design['lifestyle']['eyebrow'] }}</span>
<h2 id="lifestyle-title">@foreach($design['lifestyle']['title'] as $line){{ $line }}<br>@endforeach</h2>
</div>
<p>Discover the details that make a difference to your day.</p>
</div>
<div class="lifestyle-layout" data-service-tabs>
<div class="lifestyle-tabs" role="tablist" aria-label="Explore service categories" aria-orientation="vertical">@foreach($design['lifestyle']['tabs'] as $tab)<button type="button" role="tab" id="care-tab-{{ $loop->index }}" aria-controls="care-panel-{{ $loop->index }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}" tabindex="{{ $loop->first ? '0' : '-1' }}">{{ $tab['label'] }}<span aria-hidden="true">+</span>
</button>@endforeach</div>
<div class="lifestyle-panels">@foreach($design['lifestyle']['tabs'] as $tab)<article class="lifestyle-panel" id="care-panel-{{ $loop->index }}" role="tabpanel" aria-labelledby="care-tab-{{ $loop->index }}" tabindex="0" @unless($loop->first) hidden @endunless>
<img src="{{ asset('assets/images/'.$tab['image']) }}" alt="{{ $tab['alt'] }}" width="1200" height="800" loading="lazy">
<div class="lifestyle-caption">
<div>
<h3>{{ $tab['title'] }}</h3>
<p>{{ $tab['copy'] }}</p>
</div>
<a class="button button-outline" href="{{ route('services.index', ['category' => $tab['category']]) }}">Explore</a>
</div>
</article>@endforeach</div>
</div>
</div>
    </section>

    <section class="cin-section container cinematic-approach" id="approach" aria-labelledby="approach-title">
<div class="cin-section-heading">
<div>
<span class="eyebrow">{{ $design['approach']['eyebrow'] }}</span>
<h2 id="approach-title">@foreach($design['approach']['title'] as $line){{ $line }}<br>@endforeach</h2>
</div>
<p>A considered approach to finding help. Clear information, your own preferences, and a place to keep it together.</p>
</div>
<div class="approach-layout">
<img src="{{ asset('assets/images/'.$design['approach']['image']) }}" alt="Natural textures and soft light in a contemporary living room" width="1000" height="900" loading="lazy" data-reveal>
<div class="approach-items">@foreach($design['approach']['items'] as $item)<div data-reveal>
<h3>{{ $item['title'] }}</h3>
<p>{{ $item['copy'] }}</p>
</div>@endforeach<a class="text-link" href="{{ route('services.index') }}">Find your starting point</a>
</div>
</div>
</section>

    <section class="cin-section cinematic-request" id="your-place" aria-labelledby="request-title">
<div class="container">
<div class="cin-section-heading">
<div>
<span class="eyebrow">{{ $design['request']['eyebrow'] }}</span>
<h2 id="request-title">@foreach($design['request']['title'] as $line){{ $line }}<br>@endforeach</h2>
</div>
<p>{{ $design['request']['description'] }}</p>
</div>
<div class="request-layout">
<figure data-reveal>
<img src="{{ asset('assets/images/'.$design['request']['image']) }}" alt="A welcoming home surrounded by trees at dusk" width="1100" height="800" loading="lazy">
<figcaption>Your home. Your everyday.</figcaption>
</figure>
<div class="request-steps">@foreach($design['request']['steps'] as $step)<div>
<h3>{{ $step['title'] }}</h3>
<p>{{ $step['copy'] }}</p>
</div>@endforeach<a class="button button-primary" href="{{ route('bidding-posts.index') }}">Create a service request</a>
</div>
</div>
</div>
</section>

    <section class="container cinematic-ending" id="begin" aria-labelledby="begin-title">
<div>
<span class="eyebrow">{{ $design['ending']['eyebrow'] }}</span>
<h2 id="begin-title">@foreach($design['ending']['title'] as $line){{ $line }}<br>@endforeach</h2>
</div>
<div>
<p>{{ $design['ending']['copy'] }}</p>
<div class="ending-actions">
<a class="button button-primary" href="{{ route('register') }}">{{ $design['ending']['primary'] }}</a>
<a class="button button-outline" href="{{ auth()->user()?->account_type === 'provider' ? route('provider.dashboard') : route('dashboard') }}">{{ $design['ending']['secondary'] }}</a>
</div>
<p class="ending-note">{{ $design['ending']['note'] }}</p>
</div>
</section>
</main>
<footer class="cinematic-footer">
<div class="container footer-story">
<div>
<a class="cinematic-brand" href="{{ route('home') }}">{{ $design['brand'] }}</a>
<h2>A LITTLE HELP.<br>A LOT MORE LIVING.</h2>
<p>Thoughtful care for your home, your car and your everyday.</p>
</div>
<nav aria-label="Footer navigation">
<a href="#overview">Our approach</a>
<a href="{{ route('services.index') }}">Service catalog</a>
<a href="{{ route('bidding-posts.index') }}">Your requests</a>
<a href="{{ auth()->user()?->account_type === 'provider' ? route('provider.profile.edit') : route('profile.edit') }}">Your profile</a>
<a href="{{ route('login') }}">Your account</a>
</nav>
</div>
<div class="container footer-bottom">
<span>&copy; {{ date('Y') }} {{ $design['brand'] }}</span>
<span>Everyday services. A little closer to home.</span>
</div>
</footer>
</body>
</html>
