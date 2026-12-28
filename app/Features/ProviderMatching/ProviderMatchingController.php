<?php

namespace App\Features\ProviderMatching;

use App\Models\ProviderProfile;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;

class ProviderMatchingController
{
    public function __invoke(ProviderMatchingRequest $request): Response
    {
        $filters = $request->validated();
        $query = ProviderProfile::query()
            ->select(['id', 'user_id', 'headline', 'bio', 'categories', 'service_area', 'years_experience', 'hourly_rate', 'service_latitude', 'service_longitude'])
            ->with('user:id,name,account_type,account_status')
            ->whereHas('user', fn ($users) => $users->where('account_type', 'provider')->where('account_status', 'active'));

        if (! empty($filters['category'])) {
            $query->whereJsonContains('categories', $filters['category']);
        }

        if (! empty($filters['area'])) {
            // Escape LIKE wildcards so the selected area is treated as literal text.
            $area = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], trim($filters['area'])).'%';
            $query->whereRaw("service_area LIKE ? ESCAPE '!'", [$area]);
        }

        $hasLocation = isset($filters['latitude'], $filters['longitude']);
        if ($hasLocation) {
            // Apply eligibility in SQL first. PHP math works identically on SQLite and MariaDB.
            $matches = $query->get()->map(function ($profile) use ($filters) {
                $distance = $profile->service_latitude !== null && $profile->service_longitude !== null
                    ? StraightLineDistance::kilometers((float) $filters['latitude'], (float) $filters['longitude'], (float) $profile->service_latitude, (float) $profile->service_longitude)
                    : null;
                $profile->setAttribute('matching_distance', $distance);

                return $profile;
            })->sort(fn ($a, $b) => ($a->matching_distance ?? INF) <=> ($b->matching_distance ?? INF)
                ?: strcmp($a->service_area, $b->service_area) ?: $a->id <=> $b->id)->values();
            $page = (int) ($filters['page'] ?? 1);
            $providers = new LengthAwarePaginator($matches->forPage($page, 12)->values(), $matches->count(), 12, $page, [
                'path' => $request->url(), 'query' => $filters,
            ]);
        } else {
            $providers = $query->orderBy('service_area')->orderBy('id')->paginate(12)->withQueryString();
        }

        return response()->view('features.provider-matching.index', [
            'providers' => $providers,
            'hasLocation' => $hasLocation,
            'filters' => $filters,
            'categories' => config('tasks.categories'),
            'activePage' => 'services',
            'pageLabel' => 'Find nearby providers',
        ])->header('Cache-Control', 'no-store, private')->header('Referrer-Policy', 'no-referrer');
    }
}
