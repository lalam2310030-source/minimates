<?php

/*
 * Feature: Customer profile / Input validation.
 * How it works: Checks contact fields, password confirmation and photo MIME, size and dimensions before updates.
 */

namespace App\Features\Profile;

use App\Rules\PasswordBytes;
use App\Rules\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Feature: Profile. Validate role, normalize safe input, and define server-side constraints. */
class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->account_type === 'customer';
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => strtolower(trim($this->input('email')))]);
        }
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:100', 'not_regex:/[\x00-\x1F\x7F]/'],
            'email' => ['required', 'email', 'max:150', Rule::unique('users')->ignore($this->user()->id)],
            'phone' => ['bail', 'required', 'string', 'max:20', new PhoneNumber],
            'current_password' => ['nullable', 'string'],
            'new_password' => ['bail', 'nullable', 'required_with:confirm_password', 'string', 'min:8', 'max:72', new PasswordBytes],
            'confirm_password' => ['nullable', 'required_with:new_password', 'string', 'same:new_password'],
            'remove_photo' => ['sometimes', 'boolean'],
            'profile_photo' => ['nullable', 'prohibited_if:remove_photo,1', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:max_width=4096,max_height=4096'],
        ];
    }
}
