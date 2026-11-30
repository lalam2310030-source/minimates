<?php

/* Feature: Login validation. Enforce this form's input rules before its controller runs. */

namespace App\Features\Login;

use App\Features\Auth\Concerns\NormalizesEmail;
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
        return ['email' => ['required', 'email', 'max:150'], 'password' => ['required', 'string'], 'remember' => ['sometimes', 'boolean']];
    }

    public function throttleKey(): string
    {
        return 'login:'.hash('sha256', $this->validated('email').'|'.$this->ip());
    }
}
