<?php

namespace App\Features\ProviderBidding;

use Illuminate\Foundation\Http\FormRequest;

class StoreBidRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->account_type === 'provider';
    }

    public function rules(): array
    {
        return [
            'commission_policy_id' => ['required', 'integer', 'min:1'],
            'amount' => ['bail', 'required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:99999999.99'],
            'message' => ['bail', 'required', 'string', 'min:20', 'max:2000'],
        ];
    }

    public function attributes(): array
    {
        return ['message' => 'proposal message', 'amount' => 'bid amount'];
    }
}
