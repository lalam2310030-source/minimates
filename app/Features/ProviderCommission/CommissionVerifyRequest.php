<?php

namespace App\Features\ProviderCommission;

use App\Features\Payments\FinancialRequest;

class CommissionVerifyRequest extends FinancialRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('pay', $this->route('obligation')) ?? false;
    }

    public function rules(): array
    {
        return ['confirmed' => ['accepted']];
    }
}
