{{-- Feature: Service catalog / Details.
How it works: Displays the selected service, photo gallery, sample price and the pending booking request entry point. --}}
@php($workspaceTheme = auth()->check() && auth()->user()->account_type === 'customer')
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="description" content="Explore service details in the MiniMates sample catalog.">
<title>
<?= $service ? mmEscape($service['name']) : 'Service not found' ?> | MiniMates</title>
@include('components.assets', ['feature' => 'catalog', 'workspaceTheme' => $workspaceTheme])
</head>
<body class="customer-page {{ $workspaceTheme ? 'dashboard-workspace' : '' }}">
<a class="skip-link" href="#main">Skip to content</a>
<div class="customer-shell">
@include('components.sidebar')
@if($workspaceTheme)<button class="dashboard-nav-backdrop" type="button" aria-label="Close navigation" data-dashboard-backdrop></button>@endif
<main class="customer-main" id="main">
@include('components.header')
<div class="customer-content detail-content">
<nav class="breadcrumb" aria-label="Breadcrumb">
<a href="{{ route('services.index') }}">Explore services</a>
<span>/</span>
<span aria-current="page">
<?= $service ? mmEscape($service['name']) : 'Not found' ?>
</span>
</nav>
<?php if (!$service): ?>
<section class="empty-state">
<?= mmIcon('search') ?>
<h1>We couldn't find that service.</h1>
<p>Head back to the catalog to find your next starting point.</p>
<a class="button button-primary" href="{{ route('services.index') }}">
<span class="button-icon">
<?php echo mmIcon('search'); ?>
</span>Explore services</a>
</section>
<?php else: ?>
<section class="service-detail-hero">
<div class="detail-gallery">
<div class="detail-main-image">
<img id="service-photo" src="{{ asset('assets/images/' . $photos[0]) }}" alt="<?= mmEscape($service['name']) ?> service illustration" width="700" height="540" fetchpriority="high">
</div>
<?php if (count($photos) > 1): ?>
<div class="detail-thumbnails" aria-label="Service photo gallery">
<?php foreach ($photos as $i => $photo): ?>
<button class="gallery-thumbnail <?= $i === 0 ? 'is-selected' : '' ?>" type="button" data-gallery-src="{{ asset('assets/images/' . $photo) }}" aria-label="View <?= mmEscape(str_replace(['.jpg', '-'], ['', ' '], $photo)) ?> photo" aria-pressed="<?= $i === 0 ? 'true' : 'false' ?>">
<img src="{{ asset('assets/images/' . $photo) }}" alt="" width="160" height="110" loading="lazy">
</button>
<?php endforeach; ?>
</div>
<?php endif; ?>
</div>
<div class="detail-summary">
<span class="detail-category-label">
<?= mmIcon($service['category']) ?>
<?= mmEscape($service['category_label']) ?>
</span>
<h1>
<?= mmEscape($service['name']) ?>
</h1>
<span class="detail-step-label">STEP 2 &middot; REVIEW THE SERVICE</span>
<p class="detail-lead">
<?= mmEscape($service['description']) ?>
</p>
<div class="detail-price-row">
<span>Sample starting price</span>
<strong>&#2547;<?= number_format($service['price']) ?>
<small>/ service</small>
</strong>
</div>
<div class="notice">
<span class="notice-icon">
<?= mmIcon('clock') ?>
</span>
<div>
<strong>A preview of what's possible</strong>
<p>This is a sample listing. Providers and prices are sample information. Availability and provider verification are not live.</p>
</div>
</div>
<a class="button button-primary detail-book-button" href="{{ route('bookings.create', ['service' => $service['id']]) }}">
<span class="button-icon"><?= mmIcon('calendar') ?>
</span>Request Booking</a>
<p class="detail-safe-note" id="booking-note">Next: choose your preferred date and location. Your request will be saved as pending, without a confirmed provider assignment.</p>
</div>
</section>
<div class="detail-content-grid">
<div class="detail-main-column">
<section class="detail-card" data-reveal>
<span class="eyebrow">A CLOSER LOOK</span>
<h2>About this service</h2>
<p>
<?= mmEscape($service['description']) ?>
</p>
<p>Use this catalog to explore the types of help available for everyday home needs. Listed prices are examples from the current sample catalog, rather than a confirmed quote.</p>
</section>
<section class="detail-card provider-detail-card" data-reveal>
<span class="eyebrow">THE SAMPLE PROVIDER</span>
<h2>A name behind the service</h2>
<div class="provider-profile-detail">
<span class="provider-profile-avatar">
<?= mmIcon('user') ?>
</span>
<div>
<h3>
<?= mmEscape($service['provider']) ?>
</h3>
<p>Sample provider information from the MiniMates catalog. This is not a verified or bookable provider profile.</p>
</div>
</div>
</section>
<section class="detail-card" data-reveal>
<span class="eyebrow">GOOD TO KNOW</span>
<h2>A few helpful details</h2>
<div class="faq-list" id="booking-availability" tabindex="-1">
<details open>
<summary>Can I book this service now?</summary>
<p>Yes. Customers can submit a pending booking request with a preferred date and service address. Log in to continue. Provider confirmation, availability checks and payments are not available in this version.</p>
</details>
<details>
<summary>Is this a confirmed price?</summary>
<p>No. The starting price belongs to the sample catalog and does not represent a confirmed quote or current availability.</p>
</details>
<details>
<summary>Where can I see my recorded bookings?</summary>
<p>Log in with a customer account and open <a href="{{ route('bookings.index') }}">My Bookings</a> to view all your requests and recorded history.</p>
</details>
</div>
</section>
</div>
<aside class="detail-side-column">
<section class="price-card">
<span class="eyebrow">AT A GLANCE</span>
<h2>Service overview</h2>
<div class="price-card-row">
<span>Category</span>
<strong>
<?= mmEscape($service['category_label']) ?>
</strong>
</div>
<div class="price-card-row">
<span>Starting price</span>
<strong>&#2547;<?= number_format($service['price']) ?>
</strong>
</div>
<div class="price-card-row">
<span>Listing type</span>
<strong>Sample</strong>
</div>
<a class="button button-outline" href="{{ route('services.index') }}?category=<?= mmEscape($service['category']) ?>">Explore this category</a>
</section>
<section class="help-card">
<?= mmIcon('search') ?>
<h3>Still looking around?</h3>
<p>Try a different category or narrow your search to find the right kind of help.</p>
<a class="text-link" href="{{ route('services.index') }}">Back to the catalog</a>
</section>
</aside>
</div>
<?php endif; ?>
<footer class="customer-footer">
<span>&copy; <?= date('Y') ?> MiniMates</span>
<span>Everyday services, made easier.</span>
</footer>
</div>
</main>
</div>
</body>
</html>
