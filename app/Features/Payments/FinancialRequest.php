<?php

namespace App\Features\Payments;

use Illuminate\Foundation\Http\FormRequest;

abstract class FinancialRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        // Only these non-sensitive form fields may enter validation or flashed input.
        $safe = $this->only(array_merge(array_keys($this->rules()), ['_token', '_method']));
        $this->replace($safe);
        // FormRequests are cloned; Laravel flashes the original bound Request on failure.
        $this->container->make('request')->replace($safe);
        foreach (['reason'] as $key) {
            if (is_string($this->input($key))) {
                $this->merge([$key => trim($this->input($key))]);
            }
        }
    }
}
