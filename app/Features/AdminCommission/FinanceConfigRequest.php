<?php

namespace App\Features\AdminCommission;

use App\Features\Payments\FinancialRequest;

class FinanceConfigRequest extends FinancialRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-platform') ?? false;
    }

    public function rules(): array
    {
        $common = ['confirmed' => ['accepted'], 'reason' => ['required', 'string', 'min:20', 'max:2000', 'regex:/\S/u'], 'expected_version' => ['required', 'integer', 'min:0']];
        if ($this->routeIs('admin.commission.update')) {
            return $common + ['rate' => ['required', 'string', 'regex:/^\d{1,3}(\.\d{1,2})?$/']];
        }
        if ($this->routeIs('admin.offers.activate', 'admin.offers.deactivate')) {
            return $common;
        }

        return $common + ['title' => ['required', 'string', 'max:120'], 'code' => ['required', 'string', 'max:40', 'regex:/^[A-Za-z0-9_-]+$/'],
            'eligible_method' => ['required', 'in:digital,card,minipay'], 'discount_type' => ['required', 'in:fixed,percentage'],
            'discount_value' => ['required', 'string', 'regex:/^\d{1,10}(\.\d{1,2})?$/'], 'maximum_discount' => ['required', 'string', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'minimum_order' => ['required', 'string', 'regex:/^\d{1,10}(\.\d{1,2})?$/'], 'starts_at' => ['required', 'date'], 'ends_at' => ['required', 'date', 'after:starts_at'],
            'usage_limit' => ['required', 'integer', 'min:1', 'max:1000000'], 'per_customer_limit' => ['required', 'integer', 'min:1', 'max:1000000', 'lte:usage_limit'],
            'first_payment_only' => ['nullable', 'boolean']];
    }
}
