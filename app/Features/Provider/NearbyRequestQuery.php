<?php

namespace App\Features\Provider;

use App\Features\ProviderMatching\StraightLineDistance;
use App\Models\BiddingPost;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class NearbyRequestQuery
{
    public function forProvider(User $provider, array $filters): Builder
    {
        $profile = $provider->providerProfile;
        $query = BiddingPost::available()
            ->select(['bidding_posts.id', 'category', 'public_service_area', 'budget_min', 'budget_max', 'preferred_date', 'bidding_deadline'])
            ->where('customer_id', '!=', $provider->id)
            ->whereDoesntHave('bids', fn ($bids) => $bids->where('provider_id', $provider->id));
        $query->whereIn('category', $profile?->categories ?? []);
        $area = trim($profile?->service_area ?? '');
        if ($area === '') {
            $query->whereRaw('1 = 0');
        } else {
            // Literal area phrases in either direction, without guessing or geocoding.
            $query->whereRaw("TRIM(COALESCE(public_service_area, location)) <> ''")
                ->whereRaw('(INSTR(LOWER(COALESCE(public_service_area, location)), LOWER(?)) > 0 OR INSTR(LOWER(?), LOWER(COALESCE(public_service_area, location))) > 0)', [$area, $area]);
        }
        if (! empty($filters['category'])) {
            $query->where('category', $filters['category']);
        }
        if (! empty($filters['q'])) {
            $query->whereRaw("title LIKE ? ESCAPE '!'", [self::pattern($filters['q'])]);
        }
        if (! empty($filters['location'])) {
            $query->whereRaw("COALESCE(public_service_area, location) LIKE ? ESCAPE '!'", [self::pattern($filters['location'])]);
        }
        if (isset($filters['budget_min'])) {
            $query->where('budget_max', '>=', $filters['budget_min']);
        }
        if (isset($filters['budget_max'])) {
            $query->where('budget_min', '<=', $filters['budget_max']);
        }
        $validOrigin = $profile && is_numeric($profile->service_latitude) && is_numeric($profile->service_longitude)
            && abs((float) $profile->service_latitude) <= 90 && abs((float) $profile->service_longitude) <= 180;
        if ($validOrigin) {
            $connection = $query->getConnection();
            if ($connection->getDriverName() === 'sqlite') {
                // SQLite lacks native trig functions in the project's PHP build.
                $connection->getPdo()->sqliteCreateFunction('mm_haversine', StraightLineDistance::kilometers(...), 4);
                $expression = 'mm_haversine(?, ?, service_latitude, service_longitude)';
                $bindings = [(float) $profile->service_latitude, (float) $profile->service_longitude];
            } else {
                [$expression, $bindings] = StraightLineDistance::sqlExpression((float) $profile->service_latitude, (float) $profile->service_longitude);
            }
            $query->selectRaw('CASE WHEN service_latitude BETWEEN -90 AND 90 AND service_longitude BETWEEN -180 AND 180 THEN '.$expression.' ELSE NULL END AS nearby_distance', $bindings);
        } else {
            $query->selectRaw('NULL AS nearby_distance');
        }
        if (($filters['sort'] ?? 'nearest') === 'nearest') {
            $query->orderByRaw('nearby_distance IS NULL')->orderBy('nearby_distance');
        } else {
            [$column, $direction] = match ($filters['sort']) {
                'deadline' => ['bidding_deadline', 'asc'], 'budget_high' => ['budget_max', 'desc'],
                'budget_low' => ['budget_min', 'asc'], default => ['created_at', 'desc'],
            };
            $query->orderBy($column, $direction);
        }

        return $query->orderBy('bidding_posts.id');
    }

    private static function pattern(string $area): string
    {
        return '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $area).'%';
    }
}
