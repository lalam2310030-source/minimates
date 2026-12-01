<?php

namespace App\Features\Provider;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TaskFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->account_type === 'provider';
    }

    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:150'],
            'category' => ['nullable', Rule::in(array_keys(config('tasks.categories')))],
            'location' => ['nullable', 'string', 'max:255'],
            'budget_min' => ['nullable', 'numeric', 'min:0', 'max:99999999.99'],
            'budget_max' => ['nullable', 'numeric', 'min:0', 'max:99999999.99', ...($this->filled('budget_min') ? ['gte:budget_min'] : [])],
            'sort' => ['nullable', Rule::in(['newest', 'deadline', 'budget_high', 'budget_low'])],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ];
    }
}
