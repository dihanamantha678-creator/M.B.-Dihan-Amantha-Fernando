<?php

namespace App\Http\Requests\Profile;

use App\Http\Requests\Concerns\ValidatesHomeLocation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Rules for updating your own profile and home location (FR-03). */
class ProfileUpdateRequest extends FormRequest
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
            // The email must be unique, but keeping your own email is allowed.
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($this->user())],
            'phone' => ['required', 'regex:/^0\d{9}$/'],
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
