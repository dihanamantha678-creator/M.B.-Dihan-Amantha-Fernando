<?php

namespace App\Http\Requests\Auth;

use App\Http\Requests\Concerns\ValidatesHomeLocation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

/** Rules for the civilian registration form (FR-01). */
class RegisterRequest extends FormRequest
{
    use ValidatesHomeLocation;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['required', 'regex:/^0\d{9}$/'],
            'password' => ['required', 'confirmed', Password::defaults()],
            ...$this->homeLocationRules(),
        ];
    }

    public function messages(): array
    {
        return [
            'phone.regex' => 'Enter a 10-digit Sri Lankan phone number, for example 0771234567.',
            ...$this->homeLocationMessages(),
        ];
    }
}
