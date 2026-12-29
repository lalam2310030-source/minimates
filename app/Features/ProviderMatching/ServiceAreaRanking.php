<?php

namespace App\Features\ProviderMatching;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

class ServiceAreaRanking implements ProviderRanking
{
    public function paginate(Builder $query, ProviderMatchingRequest $request): LengthAwarePaginator
    {
        return $query->orderBy('service_area')->orderBy('id')->paginate(12)->withQueryString();
    }
}
