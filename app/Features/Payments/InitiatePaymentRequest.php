<?php

namespace App\Features\Payments;

use App\Models\Payment;

class InitiatePaymentRequest extends FinancialRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Payment::class) ?? false;
    }

    public function rules(): array
    {
        return ['assignment_id' => ['required', 'integer', 'min:1'], 'confirmed' => ['accepted']];
    }
}
