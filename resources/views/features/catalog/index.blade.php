{{-- Feature: Service catalog / Browse.
How it works: Renders the selected filters and matching service cards supplied by CatalogController. --}}
@php($workspaceTheme = auth()->check() && auth()->user()->account_type === 'customer')
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="description" content="Explore the MiniMates sample home service catalog.">
<title>Explore Services | MiniMates</title>
@include('components.assets', ['feature' => 'catalog', 'workspaceTheme' => $workspaceTheme])
</head>
<body class="customer-page {{ $workspaceTheme ? 'dashboard-workspace' : '' }}">
<a class="skip-link" href="#main">Skip to content</a>
<div class="customer-shell">
@include('components.sidebar')
@if($workspaceTheme)<button class="dashboard-nav-backdrop" type="button" aria-label="Close navigation" data-dashboard-backdrop></button>@endif
<main class="customer-main" id="main">
@include('components.header')
<div class="customer-content">
    <nav class="breadcrumb" aria-label="Breadcrumb">
<a href="{{ route('home') }}">Home</a>
<span>/</span>
<span aria-current="page">Explore services</span>
</nav>
    <section class="listing-heading">
<div>
<span class="eyebrow">FOR YOUR HOME. FOR YOUR EVERYDAY.</span>
<h1>What can we help with?</h1>
<p>Search or choose a category, then select View details on a service to review its price and availability.</p>
</div>
<span class="catalog-label">Sample catalog</span>
</section>
    <section class="filter-panel" aria-label="Search and filter services">
<form action="{{ route('services.index') }}" method="get" role="search">
<div class="filter-search">
<label class="input-shell">
<?= mmIcon('search') ?>
<input type="search" name="q" value="<?= mmEscape($query) ?>" placeholder="What service are you looking for?" aria-label="Search services">
</label>
<button class="button button-primary" type="submit">
<span class="button-icon">
<?php echo mmIcon('search'); ?>
</span>Find services</button>
</div>
<div class="filter-controls">
        <label class="filter-select">
<span>Category</span>
<select name="category">
<option value="">All categories</option>
<?php foreach ($categories as $key => $label): ?>
<option value="<?= mmEscape($key) ?>" <?= $category === $key ? 'selected' : '' ?>>
<?= mmEscape($label) ?>
</option>
<?php endforeach; ?>
</select>
</label>
        <label class="filter-select">
<span>Starting price</span>
<select name="price">
<option value="">Any price</option>
<option value="under-1000" <?= $price === 'under-1000' ? 'selected' : '' ?>>Under &#2547;1,000</option>
<option value="1000-2000" <?= $price === '1000-2000' ? 'selected' : '' ?>>&#2547;1,000&ndash;2,000</option>
<option value="over-2000" <?= $price === 'over-2000' ? 'selected' : '' ?>>Above &#2547;2,000</option>
</select>
</label>
        <label class="filter-select">
<span>Sort by</span>
<select name="sort">
<option value="">Catalog order</option>
<option value="price-low" <?= $sort === 'price-low' ? 'selected' : '' ?>>Price: low to high</option>
<option value="price-high" <?= $sort === 'price-high' ? 'selected' : '' ?>>Price: high to low</option>
<option value="name" <?= $sort === 'name' ? 'selected' : '' ?>>Name: A to Z</option>
</select>
</label>
<a class="button button-quiet reset-filters" href="{{ route('services.index') }}">Reset filters</a>
    </div>
</form>
</section>
@auth
<?php if (auth()->user()->isCustomer()): ?>
<p class="provider-discovery-link"><a class="button button-outline" href="{{ route('customer.providers.index') }}">Find provider profiles by area</a></p>
<?php endif; ?>
@endauth
    <nav class="category-pills" aria-label="Service categories">
<a class="category-pill <?= $category === '' ? 'is-selected' : '' ?>" href="<?= mmEscape($categoryUrl('')) ?>" <?= $category === '' ? 'aria-current="true"' : '' ?>>All services</a>
<?php foreach ($categories as $key => $label): ?>
<a class="category-pill <?= $category === $key ? 'is-selected' : '' ?>" href="<?= mmEscape($categoryUrl($key)) ?>" <?= $category === $key ? 'aria-current="true"' : '' ?>>
<?= mmEscape($label) ?>
</a>
<?php endforeach; ?>
</nav>
    <div class="listing-results-heading">
<h2>
<?= $query !== '' ? 'Search results' : ($category !== '' ? mmEscape($categories[$category]) : 'Explore the catalog') ?>
<span>
<?= count($filtered) ?>
</span>
</h2>
<p>Sample listings. Booking requests remain unconfirmed.</p>
</div>
    <?php if (!$filtered): ?>
<section class="empty-state">
<?= mmIcon('search') ?>
<h2>A little further afield?</h2>
<p>No services match these filters. Try another search or explore all categories.</p>
<a class="button button-outline" href="{{ route('services.index') }}">
<span class="button-icon">
<?php echo mmIcon('close'); ?>
</span>Clear filters</a>
</section>
<?php else: ?>
<div class="listing-service-grid">
<?php foreach ($filtered as $service) mmServiceCard($service); ?>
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
