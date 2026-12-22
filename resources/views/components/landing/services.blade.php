<section class="services-intro section-pad" id="collection" aria-labelledby="services-title" data-ribbon-section>
    <div class="section-label"><span>GOOD HELP STARTS HERE</span><span>(02 — SERVICES)</span></div>
    <div class="section-heading"><h2 id="services-title" data-animate>What we<br><em>offer.</em></h2><div><p>Different tasks. One place to start.<br>Explore our service catalog.</p><a class="button button-light" href="{{ route('services.index') }}">All services <span aria-hidden="true">+</span></a></div></div>
    <nav class="category-index" aria-label="Service categories">@foreach($categories as $key => $label)<a href="{{ route('services.index', ['category' => $key]) }}">{{ $label }}<span aria-hidden="true">+</span></a>@endforeach</nav>
</section>
@foreach(array_slice($services, 0, 4) as $service)
    @include('components.landing.service-panel', ['service' => $service, 'panelIndex' => $loop->index])
@endforeach
