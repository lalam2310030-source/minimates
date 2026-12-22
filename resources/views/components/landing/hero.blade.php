<section class="hero" aria-labelledby="hero-title" data-ribbon-section>
    <div class="hero-topline"><span>LOCAL HELP. BIG POSSIBILITIES.</span><span>HOME / CAR / EVERYDAY</span></div>
    <div class="hero-heading"><h1 id="hero-title"><span data-hero-line>YOUR HOME.</span><span data-hero-line>OUR HELP<span class="outline-period">.</span></span></h1></div>
    <div class="hero-object" data-object aria-hidden="true">@include('components.landing.object', ['kind' => 'home', 'objectId' => 'hero'])<span class="object-sticker">A LITTLE<br>HELP GOES<br><em>A LONG WAY.</em></span></div>
    <div class="hero-bottom"><p class="hero-tagline">Less on your list.<br><em>More to your life.</em></p><div class="hero-description"><p>From the little fixes to the big to-dos. Find a helping hand for your home, your car, and everything in between.</p><div class="actions"><a class="button button-dark" href="{{ route('services.index') }}">Find a service <span aria-hidden="true">+</span></a><a class="text-link" href="{{ route('register', ['account_type' => 'provider']) }}">Become a provider</a></div></div></div>
    <div class="hero-foot"><span>A LITTLE HELP. A LOT MORE LIVING.</span><a href="#overview">SCROLL TO DISCOVER <span aria-hidden="true">↓</span></a><span>01 — MINIMATES</span></div>
</section>
