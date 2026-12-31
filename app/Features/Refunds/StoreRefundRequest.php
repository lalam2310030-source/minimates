<?php

namespace App\Features\Refunds;

use App\Features\Payments\FinancialRequest;

class StoreRefundRequest extends FinancialRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('pay', $this->route('payment')) ?? false;
    }

    public function rules(): array
    {
        return ['requested_amount' => ['required', 'string', 'regex:/^\d{1,10}(?:\.\d{1,2})?$/D'], 'reason' => ['required', 'string', 'min:20', 'max:2000', 'regex:/\S/u'],
            'dispute_id' => ['nullable', 'integer', 'min:1'], 'confirmed' => ['accepted']];
    }
}
