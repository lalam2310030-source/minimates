<?php

namespace App\Features\Refunds;

use App\Features\Payments\FinancialRequest;
use Illuminate\Validation\Rule;

class FinancialDecisionRequest extends FinancialRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'min:20', 'max:2000', 'regex:/\S/u'], 'confirmed' => ['accepted'], 'expected_status' => ['required', 'string', Rule::in(['submitted', 'under_review', 'approved', 'pending', 'pending_cash_confirmation', 'cash_acknowledged', 'partially_refunded'])]];
    }
}
