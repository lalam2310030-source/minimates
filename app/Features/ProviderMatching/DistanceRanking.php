<?php

namespace App\Features\ProviderMatching;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

class DistanceRanking implements ProviderRanking
{
    public function paginate(Builder $query, ProviderMatchingRequest $request): LengthAwarePaginator
    {
        $filters = $request->validated();
        // Rank all eligible profiles before slicing pages; missing coordinates sort last.
        $matches = $query->get()->map(function ($profile) use ($filters) {
            $distance = $profile->service_latitude !== null && $profile->service_longitude !== null
                ? StraightLineDistance::kilometers((float) $filters['latitude'], (float) $filters['longitude'], (float) $profile->service_latitude, (float) $profile->service_longitude)
                : null;
            $profile->setAttribute('matching_distance', $distance);

            return $profile;
        })->sort(fn ($a, $b) => ($a->matching_distance ?? INF) <=> ($b->matching_distance ?? INF)
            ?: strcmp($a->service_area, $b->service_area) ?: $a->id <=> $b->id)->values();
        $page = (int) ($filters['page'] ?? 1);

        return new LengthAwarePaginator($matches->forPage($page, 12)->values(), $matches->count(), 12, $page, [
            'path' => $request->url(), 'query' => $filters,
        ]);
    }
}
