<?php

namespace App\Features\ProviderMatching;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

interface ProviderRanking
{
    /** Rank and paginate an already eligibility-filtered provider query. */
    public function paginate(Builder $query, ProviderMatchingRequest $request): LengthAwarePaginator;
}
