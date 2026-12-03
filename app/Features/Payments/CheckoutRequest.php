<?php

namespace App\Features\Payments;

class CheckoutRequest extends FinancialRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('pay', $this->route('payment')) ?? false;
    }

    public function rules(): array
    {
        return ['idempotency_key' => ['required', 'uuid'], 'confirmed' => ['accepted']];
    }
}
