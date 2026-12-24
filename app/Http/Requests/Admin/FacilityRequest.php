<?php

namespace App\Http\Requests\Admin;

use App\Enums\FacilityType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Add or edit a shelter or hospital (FR-49). Only admins reach it (role:admin on the routes). */
class FacilityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        // People write phone numbers with spaces or dashes: "011 234-5678" is saved as 0112345678.
        if ($this->filled('phone')) {
            $this->merge(['phone' => preg_replace('/[\s-]+/', '', (string) $this->input('phone'))]);
        }
    }

    public function rules(): array
    {
        return [
            'type' => ['required', Rule::enum(FacilityType::class)],
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'department_id')],
            'name' => ['required', 'string', 'max:150', Rule::unique('facilities', 'name')->ignore($this->route('facility'))],
            'district' => ['required', Rule::in(array_keys(config('dmeas.districts')))],
            'address' => ['nullable', 'string', 'max:255'],
            // The same Sri Lanka limits as every other location in the system.
            'latitude' => ['required', 'numeric', 'between:5.8,9.9'],
            'longitude' => ['required', 'numeric', 'between:79.5,82.0'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'phone' => ['nullable', 'regex:/^\+?[0-9]{3,15}$/'],
        ];
    }

    public function messages(): array
    {
        return [
            'type.required' => 'Choose shelter or hospital.',
            'department_id.exists' => 'Choose a department from the list.',
            'department_id.integer' => 'Choose a department from the list.',
            'name.unique' => 'There is already a shelter or hospital with this name.',
            'district.in' => 'Choose a district from the list.',
            'latitude.required' => 'Click the map, or enter the latitude.',
            'longitude.required' => 'Click the map, or enter the longitude.',
            'latitude.between' => 'This location is outside Sri Lanka.',
            'longitude.between' => 'This location is outside Sri Lanka.',
            'capacity.integer' => 'Enter the number of people, for example 300.',
            'capacity.min' => 'Enter the number of people, for example 300.',
            'phone.regex' => 'Enter a phone number, for example 0112345678.',
        ];
    }

    /** The fields to save. */
    public function facilityAttributes(): array
    {
        return $this->safe()->only(['type', 'department_id', 'name', 'district', 'address', 'latitude', 'longitude', 'capacity', 'phone']);
    }
}
