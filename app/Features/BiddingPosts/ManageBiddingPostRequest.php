<?php

/*
 * Feature: Bidding posts / Input validation.
 * How it works: Authorizes customers and validates the action, budgets, category and service/deadline dates.
 */

namespace App\Features\BiddingPosts;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Feature: BiddingPosts. Validate role, normalize safe input, and define server-side constraints. */
class ManageBiddingPostRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->account_type === 'customer';
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($this->input('action') === 'save'
                && array_key_exists('service_latitude', $this->all()) !== array_key_exists('service_longitude', $this->all())) {
                $validator->errors()->add('service_latitude', 'Supply both coordinates together, or clear both.');
            }
        }];
    }

    public function rules(): array
    {
        $rules = ['action' => ['required', Rule::in(['save', 'closed', 'cancelled', 'reopen'])], 'post_id' => [$this->input('action') === 'save' ? 'nullable' : 'required', 'integer', 'min:1']];
        if ($this->input('action') !== 'save') {
            return $rules;
        }

        return $rules + [
            'title' => ['required', 'string', 'min:5', 'max:150'],
            'category' => ['required', Rule::in(array_keys(config('tasks.categories')))],
            'description' => ['required', 'string', 'min:20', 'max:10000'],
            'location' => ['required', 'string', 'min:3', 'max:255'],
            'public_service_area' => ['nullable', 'required_with:service_latitude,service_longitude', 'string', 'min:3', 'max:255'],
            'service_latitude' => ['nullable', 'required_with:service_longitude', 'numeric', 'between:-90,90'],
            'service_longitude' => ['nullable', 'required_with:service_latitude', 'numeric', 'between:-180,180'],
            'budget_min' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:99999999.99'],
            'budget_max' => ['required', 'numeric', 'decimal:0,2', 'gte:budget_min', 'max:99999999.99'],
            'preferred_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'bidding_deadline' => ['bail', 'required', 'date_format:Y-m-d\TH:i', 'after:now', function ($a, $v, $fail) {
                if (is_string($this->input('preferred_date')) && substr($v, 0, 10) > $this->input('preferred_date')) {
                    $fail('Bidding deadline must be on or before the service date.');
                }
            }],
        ];
    }
}
