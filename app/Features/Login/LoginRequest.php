<?php

/* Feature: Login validation. Enforce this form's input rules before its controller runs. */

namespace App\Features\Login;

use App\Features\Auth\Concerns\NormalizesEmail;
use App\Rules\PasswordBytes;
use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    use NormalizesEmail;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['email' => ['required', 'email', 'max:150'], 'password' => ['bail', 'required', 'string', new PasswordBytes]];
    }
}
