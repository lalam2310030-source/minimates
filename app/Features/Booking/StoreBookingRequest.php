<?php

/* Feature: Booking validation. Accept customer instructions and a catalog ID, never ownership or pricing. */

namespace App\Features\Booking;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->account_type === 'customer';
    }

    protected function prepareForValidation(): void
    {
        foreach (['service_address', 'customer_notes'] as $field) {
            if (is_string($this->input($field))) {
                $this->merge([$field => trim($this->input($field))]);
            }
        }
    }

    public function rules(): array
    {
        return [
            'service_catalog_id' => ['bail', 'required', 'string', Rule::in(array_column(config('catalog.services'), 'id'))],
            'booking_date' => ['bail', 'required', 'date_format:Y-m-d', 'after_or_equal:'.now()->toDateString()],
            'service_address' => ['required', 'string', 'max:255'],
            'customer_notes' => ['nullable', 'string', 'max:2000'],
            'submission_token' => ['required', 'uuid'],
        ];
    }

    public function messages(): array
    {
        return [
            'service_catalog_id.in' => 'Choose a service from the current catalog.',
            'booking_date.after_or_equal' => 'Choose today or a future date in the application timezone ('.config('app.timezone').').',
            'service_address.required' => 'Enter the address where you would like the service.',
            'submission_token.required' => 'Open the booking form again before submitting your request.',
            'submission_token.uuid' => 'Open the booking form again before submitting your request.',
        ];
    }
}
