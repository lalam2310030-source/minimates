{{-- Feature: F12 nearby provider matching. Area and category matches use saved provider profiles; distance and live availability are not stored. --}}
@section('dashboard-theme', 'dashboard-workspace')
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Find active MiniMates providers by service category and service area.">
    <title>Find providers | MiniMates</title>
    @include('components.assets', ['feature' => 'provider-matching', 'workspaceTheme' => true])
</head>
<body class="customer-page dashboard-workspace">
<a class="skip-link" href="#main">Skip to content</a>
<div class="customer-shell">
    @include('components.sidebar')
    <button class="dashboard-nav-backdrop" type="button" aria-label="Close navigation" data-dashboard-backdrop></button>
    <main class="customer-main" id="main">
        @include('components.header')
        <div class="customer-content provider-matching-page">
            <nav class="breadcrumb" aria-label="Breadcrumb"><a href="{{ route('services.index') }}">Explore services</a><span>/</span><span aria-current="page">Find providers</span></nav>
            <header class="provider-matching-intro">
                <span class="eyebrow">PROVIDER DISCOVERY</span>
                <h1>Find providers in your area</h1>
                <p>Match active provider profiles by service category and the area they list. Search by a neighborhood or area name; no browser location access is used.</p>
            </header>
            @include('components.form-errors')
            @if(session('status'))<div class="notice" role="status">{{ session('status') }}</div>@endif
            <form class="provider-matching-filter" action="{{ route('customer.providers.index') }}" method="get" role="search">
                <label for="invitation-post">Request to invite providers to
                    <select id="invitation-post" name="post">
                        <option value="">Choose an open bidding post</option>
                        @foreach($eligiblePosts as $post)
                            <option value="{{ $post->id }}" @selected($selectedPost?->id === $post->id)>#{{ $post->id }} — {{ $post->title }}</option>
                        @endforeach
                    </select>
                </label>
                <label for="provider-category">Service category
                    <select id="provider-category" name="category">
                        <option value="">All categories</option>
                        @foreach($categories as $key => $label)
                            <option value="{{ $key }}" @selected(($filters['category'] ?? '') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label for="provider-area">Area
                    <input id="provider-area" type="search" name="area" value="{{ $filters['area'] ?? '' }}" minlength="2" maxlength="255" placeholder="e.g. Dhanmondi, Dhaka" autocomplete="address-level2">
                </label>
                <fieldset><legend>Service location for distance ranking (optional)</legend>
                    <p>Deliberately enter your chosen service-location coordinates to rank area matches. Leave both blank for area matching. Coordinates are used for this search, not stored in your profile or shared with providers. Search URLs contain these values; avoid sharing the URL.</p>
                    <label for="customer-latitude">Latitude</label><input id="customer-latitude" type="number" name="latitude" min="-90" max="90" step="any" value="{{ $filters['latitude'] ?? '' }}">
                    <label for="customer-longitude">Longitude</label><input id="customer-longitude" type="number" name="longitude" min="-180" max="180" step="any" value="{{ $filters['longitude'] ?? '' }}">
                </fieldset>
                <div class="provider-matching-actions">
                    <button class="button button-primary" type="submit">Find providers</button>
                    <a class="button button-quiet" href="{{ route('customer.providers.index') }}">Clear filters</a>
                </div>
            </form>
            @if($eligiblePosts->isEmpty())<p class="provider-matching-note">You need an eligible open bidding post before you can invite a provider. <a href="{{ route('bidding-posts.index') }}">Manage bidding posts</a>.</p>@endif
            @if($selectedPost && !$selectedPost->canReceiveBids())<p class="provider-matching-note">This request is no longer open for invitations. Choose another open bidding post.</p>@endif
            <aside class="provider-matching-note" aria-label="Matching limits">
                <strong>Area and schedule matches are approximate.</strong> Without coordinates, results do not show distance. With coordinates, distances use approximate provider service centers and are rounded straight-line estimates, not road distances or arrival times. Schedules are Provider-declared and may change; they do not guarantee capacity or reserve a slot. Your entered area is only used to filter this page.
            </aside>
            @if($selectedPost && $selectedPost->canReceiveBids())
                <p class="provider-matching-note">Schedule comparison for request #{{ $selectedPost->id }} on {{ $selectedPost->preferred_date->format('d M Y') }}@if($selectedPost->service_start_time && $selectedPost->service_end_time), {{ substr($selectedPost->service_start_time, 0, 5) }}–{{ substr($selectedPost->service_end_time, 0, 5) }}@else (date only)@endif, Bangladesh time. A match does not send an invitation or proposal.</p>
            @endif
            <div class="listing-results-heading">
                <h2>Matching provider profiles <span>{{ $providers->total() }}</span></h2>
                <p>{{ $hasLocation ? 'Nearest first; profiles without coordinates follow as area matches.' : (!empty($filters['area']) ? 'Area name matches; results are alphabetized by listed service area.' : 'Showing active profiles; choose an area to narrow the results.') }}</p>
            </div>
            @if($providers->isEmpty())
                <section class="empty-state provider-matching-empty">
                    <h2>No provider profiles match these filters.</h2>
                    <p>Try a broader area or another service category. Provider coverage depends on the service areas providers have entered in their profiles.</p>
                    <a class="button button-outline" href="{{ route('customer.providers.index') }}">Show active profiles</a>
                </section>
            @else
                <div class="provider-matching-results">
                    @foreach($providers as $provider)
                        <article class="provider-matching-card">
                            @if($hasLocation && $provider->matching_distance !== null)
                                <span class="provider-match-label">Approximately {{ number_format(round($provider->matching_distance)) }} km straight-line distance</span>
                            @endif
                            <span class="provider-match-label">{{ !empty($filters['area']) ? 'Area match' : 'Listed service area' }}</span>
                            <h2>{{ $provider->user->name }}</h2>
                            <p class="provider-match-name">{{ $provider->headline }}</p>
                            <p>{{ $provider->service_area }}</p>
                            <p>{{ collect($provider->categories)->map(fn ($key) => $categories[$key] ?? null)->filter()->join(' · ') }}</p>
                            <p>{{ $provider->years_experience }} years of experience</p>
                            @if($scheduleSummaries->has($provider->user_id))<p class="provider-match-schedule">{{ $scheduleSummaries->get($provider->user_id) }}</p>@endif
                            @if($selectedPost)
                                @php($invitation = $existingInvitations->get($provider->user_id))
                                @if($invitation)
                                    <p>Invitation: {{ ucfirst($invitation->displayStatus()) }}</p>
                                    @if($invitation->displayStatus() === 'pending')
                                        <form method="post" action="{{ route('customer.invitations.cancel', $invitation->id) }}">@csrf @method('PATCH')<button class="button button-outline" type="submit">Cancel invitation</button></form>
                                    @endif
                                @elseif($inviteEligible->get($provider->user_id))
                                    <form method="post" action="{{ route('customer.invitations.store') }}">@csrf
                                        <input type="hidden" name="post_id" value="{{ $selectedPost->id }}">
                                        <input type="hidden" name="provider_id" value="{{ $provider->user_id }}">
                                        <button class="button button-primary" type="submit">Invite to bid</button>
                                    </form>
                                @else
                                    <p>This provider does not match the selected request.</p>
                                @endif
                            @endif
                        </article>
                    @endforeach
                </div>
                <div class="provider-matching-pagination">{{ $providers->links() }}</div>
            @endif
            <p class="provider-matching-note">The existing booking flow records a pending service request without assigning a provider. Provider profile pages and provider-specific booking are not part of the current booking workflow.</p>
            <footer class="customer-footer"><span>&copy; {{ date('Y') }} MiniMates</span><span>Everyday services, made easier.</span></footer>
        </div>
    </main>
</div>
</body>
</html>
