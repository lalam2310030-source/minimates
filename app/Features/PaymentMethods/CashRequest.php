<?php

namespace App\Features\PaymentMethods;

use App\Features\Payments\FinancialRequest;

class CashRequest extends FinancialRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isActive() ?? false;
    }

    public function rules(): array
    {
        return ['confirmed' => ['accepted'], 'idempotency_key' => ['required', 'uuid'], 'position' => ['required', 'in:acknowledged,disputed']];
    }
}
