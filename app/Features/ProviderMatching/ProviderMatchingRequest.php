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
            'area' => ['nullable', 'required_with:latitude,longitude', 'string', 'min:2', 'max:255'],
            'latitude' => ['nullable', 'required_with:longitude', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'required_with:latitude', 'numeric', 'between:-180,180'],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'post' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
