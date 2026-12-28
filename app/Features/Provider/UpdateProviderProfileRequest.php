<?php

namespace App\Features\Provider;

use App\Rules\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProviderProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->account_type === 'provider';
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:100', 'not_regex:/[\x00-\x1F\x7F]/'],
            'phone' => ['bail', 'required', 'string', 'max:20', new PhoneNumber],
            'headline' => ['required', 'string', 'min:5', 'max:150'],
            'bio' => ['required', 'string', 'min:20', 'max:5000'],
            'categories' => ['required', 'array', 'min:1', 'max:9'],
            'categories.*' => ['required', 'string', 'distinct', Rule::in(array_keys(config('tasks.categories')))],
            'service_area' => ['required', 'string', 'min:3', 'max:255'],
            'service_latitude' => ['nullable', 'required_with:service_longitude', 'numeric', 'between:-90,90'],
            'service_longitude' => ['nullable', 'required_with:service_latitude', 'numeric', 'between:-180,180'],
            'years_experience' => ['required', 'integer', 'min:0', 'max:80'],
            'hourly_rate' => ['nullable', 'numeric', 'decimal:0,2', 'min:0.01', 'max:99999999.99'],
        ];
    }
}
