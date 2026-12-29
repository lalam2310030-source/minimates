<?php

namespace App\Features\ProviderMatching;

use App\Models\ProviderProfile;
use Illuminate\Http\Response;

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
        $ranking = $hasLocation ? new DistanceRanking : new ServiceAreaRanking;
        $providers = $ranking->paginate($query, $request);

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
