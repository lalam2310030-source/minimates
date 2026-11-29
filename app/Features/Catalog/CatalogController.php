<?php

/*
 * Feature: Home and service catalog.
 * How it works: Loads homepage configuration, filters sample services and builds service detail galleries.
 */

namespace App\Features\Catalog;

use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/** Feature: Catalog. Coordinate the request flow for this feature; keep persistence in actions and models. */
class CatalogController
{
    public function home(): View
    {
        return view('features.home.index', config('catalog') + ['design' => config('home')]);
    }

    public function index(Request $request): View
    {
        // Catalog step 1: load the shared catalog and normalize optional query filters.
        $categories = config('catalog.categories');
        $services = config('catalog.services');
        $query = is_string($request->query('q')) ? trim($request->query('q')) : '';
        $category = is_string($request->query('category')) && isset($categories[$request->query('category')]) ? $request->query('category') : '';
        $price = in_array($request->query('price'), ['under-1000', '1000-2000', 'over-2000'], true) ? $request->query('price') : '';
        $sort = in_array($request->query('sort'), ['price-low', 'price-high', 'name'], true) ? $request->query('sort') : '';
        // Catalog step 2: combine search, category, and sample-price constraints.
        $filtered = array_values(array_filter($services, function ($s) use ($query, $category, $price) {
            if ($query !== '' && stripos($s['name'].' '.$s['description'].' '.$s['category_label'], $query) === false) {
                return false;
            }
            if ($category !== '' && $s['category'] !== $category) {
                return false;
            }

            return match ($price) {
                'under-1000' => $s['price'] < 1000, '1000-2000' => $s['price'] >= 1000 && $s['price'] <= 2000, 'over-2000' => $s['price'] > 2000, default => true
            };
        }));
        // Catalog step 3: sort the matched services and preserve filters in category links.
        if ($sort !== '') {
            usort($filtered, fn ($a, $b) => match ($sort) {
                'price-low' => $a['price'] <=> $b['price'], 'price-high' => $b['price'] <=> $a['price'], default => strcasecmp($a['name'], $b['name'])
            });
        }
        $categoryUrl = fn ($key) => route('services.index', array_filter(['q' => $query, 'category' => $key, 'price' => $price, 'sort' => $sort], fn ($v) => $v !== ''));

        return view('features.catalog.index', compact('categories', 'services', 'query', 'category', 'price', 'sort', 'filtered', 'categoryUrl') + ['activePage' => 'services', 'pageLabel' => 'Explore services']);
    }

    public function show(Request $request): View
    {
        $request->validate(['service' => ['nullable', 'string']]);
        $service = collect(config('catalog.services'))->firstWhere('id', $request->query('service', 'home-cleaning'));
        abort_unless($service, 404);
        $photos = [$service['image']];
        if ($service['category'] === 'cleaning') {
            $photos = array_values(array_unique([...$photos, 'home-cleaning.jpg', 'kitchen-cleaning.jpg', 'bathroom-cleaning.jpg']));
        }

        return view('features.catalog.show', compact('service', 'photos') + ['activePage' => 'services', 'pageLabel' => 'Service details']);
    }
}
