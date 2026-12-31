<?php

namespace App\Features\ProviderCommission;

use App\Features\Payments\FinancialRequest;

class CommissionCheckoutRequest extends FinancialRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('pay', $this->route('obligation')) ?? false;
    }

    public function rules(): array
    {
        return ['confirmed' => ['accepted'], 'method' => ['required', 'in:digital,card'], 'idempotency_key' => ['required', 'uuid']];
    }
}
