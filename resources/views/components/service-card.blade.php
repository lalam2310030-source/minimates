{{-- Feature: Service catalog / Shared card.
How it works: Displays one escaped sample service, its image, starting price and real detail-page link. --}}
    <article class="service-card" data-reveal>
        <a class="service-image" href="<?= mmEscape(route('services.show', ['service' => $service['id']])) ?>" tabindex="-1" aria-hidden="true">
<img src="<?= mmEscape(asset('assets/images/' . $service['image'])) ?>" width="640" height="440" alt="" loading="lazy">
<span class="service-tag">
<?= mmIcon($service['category']) ?>
<?= mmEscape($service['category_label']) ?>
</span>
</a>
        <div class="service-info">
<span class="card-kicker">SAMPLE SERVICE</span>
<h3>
<a href="<?= mmEscape(route('services.show', ['service' => $service['id']])) ?>">
<?= mmEscape($service['name']) ?>
</a>
</h3>
<p>
<?= mmEscape($service['description']) ?>
</p>
<div class="service-bottom">
<span class="service-price">
<small>Starting from</small>
<strong>৳<?= number_format($service['price']) ?>
</strong>
</span>
<a class="button button-outline button-small" href="<?= mmEscape(route('services.show', ['service' => $service['id']])) ?>">
<span class="button-icon">
<?= mmIcon('search') ?>
</span>View details<span class="sr-only"> for <?= mmEscape($service['name']) ?>
</span>
</a>
</div>
</div>
    </article>
