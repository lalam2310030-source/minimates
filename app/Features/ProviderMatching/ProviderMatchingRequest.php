<?php

namespace App\Features\ProviderMatching;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProviderMatchingRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('area'))) {
            $area = trim($this->input('area'));
            $this->merge(['area' => $area === '' ? null : $area]);
        }
    }

    public function authorize(): bool
    {
        return $this->user()?->isCustomer() === true;
    }

    public function rules(): array
    {
        return [
            'category' => ['nullable', 'string', Rule::in(array_keys(config('tasks.categories')))],
            'area' => ['nullable', 'string', 'min:2', 'max:255'],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ];
    }
}
