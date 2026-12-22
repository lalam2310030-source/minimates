<section class="featured section-pad" aria-labelledby="featured-title" data-ribbon-section>
    <div class="section-label"><span>A FEW PLACES TO BEGIN</span><span>(04 — EXPLORE)</span></div>
    <div class="section-heading"><h2 id="featured-title" data-animate>Small tasks.<br><em>Big difference.</em></h2><a class="text-link" href="{{ route('services.index') }}">Explore the full catalog</a></div>
    <p class="catalog-notice">Our current catalog contains sample listings and starting prices. Booking requests are subject to confirmation.</p>
    <div class="featured-grid">
        @forelse(array_slice($services, 0, 6) as $service)
            <article class="featured-card" data-card><a href="{{ route('services.show', ['service' => $service['id']]) }}" class="card-photo"><img src="{{ asset('assets/images/'.$service['image']) }}" alt="{{ $service['name'] }} service illustration" width="900" height="650" loading="lazy"><span class="photo-label">{{ $service['category_label'] }}</span><span class="card-plus" aria-hidden="true">+</span></a><div class="card-title"><h3><a href="{{ route('services.show', ['service' => $service['id']]) }}">{{ $service['name'] }}</a></h3><span>BDT {{ number_format($service['price']) }}<small>Sample starting price</small></span></div></article>
        @empty
            <div class="empty-state"><h3>A little help is on its way.</h3><p>There are no services to display right now. You can still create an account and post a request.</p><a class="text-link" href="{{ route('register') }}">Create an account</a></div>
        @endforelse
    </div>
    @if(collect($services)->contains('id', 'car-wash'))<a class="car-care-link" href="{{ route('services.show', ['service' => 'car-wash']) }}">Your car deserves a little care, too. Explore car wash &amp; detailing <span aria-hidden="true">+</span></a>@endif
</section>
