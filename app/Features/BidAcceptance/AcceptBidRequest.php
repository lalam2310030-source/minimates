<?php

namespace App\Features\BidAcceptance;

use Illuminate\Foundation\Http\FormRequest;

class AcceptBidRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->account_type === 'customer';
    }

    public function rules(): array
    {
        return ['confirmed' => ['required', 'accepted']];
    }
}
