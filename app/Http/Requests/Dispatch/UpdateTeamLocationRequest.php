<?php

namespace App\Http\Requests\Dispatch;

use Illuminate\Foundation\Http\FormRequest;

/** A response team's current position (FR-37). */
class UpdateTeamLocationRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Asks ResponseTeamPolicy::updateLocation(): the team's responders and its department's officers.
        return $this->user()->can('updateLocation', $this->route('team'));
    }

    protected function prepareForValidation(): void
    {
        // The Teams page has one form per team. A separate error bag for each team
        // ("team5") shows a mistake under the right form, not under all of them.
        $this->errorBag = 'team'.$this->route('team')->id;
    }

    public function rules(): array
    {
        // The same Sri Lanka limits as the home location (ValidatesHomeLocation).
        return [
            'latitude' => ['required', 'numeric', 'between:5.8,9.9'],
            'longitude' => ['required', 'numeric', 'between:79.5,82.0'],
        ];
    }

    public function messages(): array
    {
        return [
            'latitude.required' => 'Enter the latitude, or use "Use my current location".',
            'longitude.required' => 'Enter the longitude, or use "Use my current location".',
            'latitude.between' => 'This location is outside Sri Lanka.',
            'longitude.between' => 'This location is outside Sri Lanka.',
        ];
    }
}
