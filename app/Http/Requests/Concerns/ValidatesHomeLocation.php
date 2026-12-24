<?php

namespace App\Http\Requests\Concerns;

use App\Support\Districts;
use Illuminate\Validation\Rule;

/**
 * Shared rules for a district and an optional home location,
 * used by registration (FR-01) and the profile page (FR-03).
 */
trait ValidatesHomeLocation
{
    protected function homeLocationRules(): array
    {
        return [
            'district' => ['required', Rule::in(Districts::names())],
            // Sri Lanka lies roughly between latitude 5.8-9.9 and longitude 79.5-82.0.
            'latitude' => ['nullable', 'required_with:longitude', 'numeric', 'between:5.8,9.9'],
            'longitude' => ['nullable', 'required_with:latitude', 'numeric', 'between:79.5,82.0'],
        ];
    }

    protected function homeLocationMessages(): array
    {
        return [
            'latitude.between' => 'This location is outside Sri Lanka.',
            'longitude.between' => 'This location is outside Sri Lanka.',
        ];
    }

    /** The validated data, with the district centre filled in when no GPS location was given. */
    public function validatedWithLocation(): array
    {
        $data = $this->validated();

        if (! isset($data['latitude'], $data['longitude'])) {
            [$data['latitude'], $data['longitude']] = Districts::centre($data['district']);
        }

        return $data;
    }
}
