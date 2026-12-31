<?php

namespace App\Features\ProviderVerification;

use Illuminate\Foundation\Http\FormRequest;

class StoreVerificationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isProvider() && $this->user()->isActive();
    }

    public function rules(): array
    {
        return ['professional_details' => ['required', 'string', 'min:40', 'max:4000', 'regex:/\S/u'],
            'evidence' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:4096']];
    }
}
