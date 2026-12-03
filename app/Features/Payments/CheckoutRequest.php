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
        return ['idempotency_key' => ['required', 'uuid'], 'confirmed' => ['accepted'], 'payment_method' => ['nullable', 'in:cash,digital,card,minipay'], 'promo_code' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9_-]+$/']];
    }
}
