<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Add or edit a department (FR-33). Only admins reach it (role:admin on the routes). */
class DepartmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        // Codes are short capitals, such as FIRE or DMC: "fire " becomes "FIRE".
        if ($this->has('code')) {
            $this->merge(['code' => strtoupper(trim((string) $this->input('code')))]);
        }
    }

    public function rules(): array
    {
        $department = $this->route('department'); // null when adding a new one

        $rules = [
            'name' => ['required', 'string', 'max:100', Rule::unique('departments', 'name')->ignore($department)],
            // Hotlines such as 119 are short, so 3 to 15 digits.
            'phone' => ['nullable', 'regex:/^[0-9]{3,15}$/'],
            'email' => ['nullable', 'email', 'max:255'],
        ];

        // The code is set once. The system finds departments by it (for example the
        // fallback department in config/dmeas.php), so it can't be changed later.
        if (! $department) {
            $rules['code'] = ['required', 'regex:/^[A-Z0-9_]{2,20}$/', Rule::unique('departments', 'code')];
        }

        return $rules;
    }

    public function messages(): array
    {
        return [
            'name.unique' => 'There is already a department with this name.',
            'code.regex' => 'Use 2 to 20 capital letters, digits or _, for example FIRE.',
            'code.unique' => 'Another department already uses this code.',
            'phone.regex' => 'Enter digits only, for example 119 or 0112345678.',
        ];
    }

    /** The fields to save. */
    public function departmentAttributes(): array
    {
        return $this->safe()->only(['name', 'code', 'phone', 'email']);
    }
}
