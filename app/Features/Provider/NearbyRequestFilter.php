<?php

namespace App\Features\Provider;

use Illuminate\Validation\Rule;

class NearbyRequestFilter extends TaskFilterRequest
{
    public function rules(): array
    {
        return array_replace(parent::rules(), ['sort' => ['nullable', Rule::in(['nearest', 'newest', 'deadline', 'budget_high', 'budget_low'])]]);
    }
}
