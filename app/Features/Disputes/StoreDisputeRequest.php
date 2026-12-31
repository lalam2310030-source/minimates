<?php

namespace App\Features\Disputes;

use App\Models\Dispute;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDisputeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Dispute::class) ?? false;
    }

    public function rules(): array
    {
        return ['service_type' => ['required', Rule::in(['booking', 'assignment'])], 'service_id' => ['required', 'integer', 'min:1'],
            'category' => ['required', Rule::in(array_keys(Dispute::CATEGORIES))], 'subject' => ['required', 'string', 'min:10', 'max:150', 'regex:/\S/u'],
            'description' => ['required', 'string', 'min:30', 'max:5000', 'regex:/\S/u'], 'evidence' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:4096']];
    }

    protected function prepareForValidation(): void
    {
        foreach (['subject', 'description'] as $key) {
            if (is_string($this->input($key))) {
                $this->merge([$key => trim($this->input($key))]);
            }
        }
    }
}
