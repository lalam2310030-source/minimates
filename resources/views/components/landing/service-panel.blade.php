<section class="service-panel panel-{{ $panelIndex % 3 }} section-pad" aria-labelledby="service-{{ $service['id'] }}" data-ribbon-section>
    <div class="section-label"><span>THE SERVICE COLLECTION</span><span>{{ str_pad($panelIndex + 1, 2, '0', STR_PAD_LEFT) }} / {{ min(count($services), 4) }}</span></div>
    <div class="panel-copy"><h2 id="service-{{ $service['id'] }}" data-animate>{{ $service['category_label'] }}<span class="accent-dot">.</span></h2><p>{{ $service['description'] }}</p><a class="button {{ $panelIndex % 3 === 2 ? 'button-light' : 'button-dark' }}" href="{{ route('services.index', ['category' => $service['category']]) }}">Explore service <span aria-hidden="true">+</span></a></div>
    <span class="panel-number" aria-hidden="true" data-number>{{ str_pad($panelIndex + 1, 2, '0', STR_PAD_LEFT) }}</span>
    <div class="service-object" data-object aria-hidden="true">@include('components.landing.object', ['kind' => $service['category'], 'objectId' => $service['id']])</div>
    <div class="panel-caption"><span>LESS TO DO. MORE TO ENJOY.</span><a href="{{ route('services.show', ['service' => $service['id']]) }}">View {{ $service['name'] }}</a></div>
</section>
