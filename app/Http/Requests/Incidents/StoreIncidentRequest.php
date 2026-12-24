<?php

namespace App\Http\Requests\Incidents;

use App\Enums\LocationSource;
use App\Enums\Severity;
use App\Http\Requests\Concerns\ValidatesHomeLocation;
use App\Models\Incident;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Rules for the disaster report form (FR-10, FR-11). */
class StoreIncidentRequest extends FormRequest
{
    // The same district and Sri Lanka location rules as registration and the profile page.
    use ValidatesHomeLocation;

    public function authorize(): bool
    {
        // Asks IncidentPolicy::create(): civilians and officers only.
        return $this->user()->can('create', Incident::class);
    }

    public function rules(): array
    {
        return [
            'disaster_type_id' => ['required', 'exists:disaster_types,disaster_type_id'],
            'severity' => ['required', Rule::enum(Severity::class)],
            'description' => ['required', 'string', 'min:10', 'max:2000'],
            ...$this->homeLocationRules(),
            // Filled in by the page's JavaScript: where the position came from, and its accuracy in metres.
            'location_source' => ['nullable', Rule::enum(LocationSource::class)->only([LocationSource::Gps, LocationSource::Home, LocationSource::Typed])],
            'location_accuracy' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            // Evidence (FR-14, FR-15, NFR-06). "mimes" checks the real type read from the file's
            // content, so a program renamed to photo.jpg is still rejected.
            'media' => ['nullable', 'array', 'max:'.config('dmeas.uploads.max_files')],
            'media.*' => ['file', 'mimes:'.implode(',', config('dmeas.uploads.mimes')), 'max:'.config('dmeas.uploads.max_size_kb')],
            // Without a position, or with only a rough one, officers need words to find the place.
            'location_note' => [
                'nullable',
                'required_without:latitude',
                Rule::requiredIf(fn () => $this->isRoughLocation()),
                'string',
                'max:255',
            ],
        ];
    }

    public function messages(): array
    {
        $maxFiles = config('dmeas.uploads.max_files');
        $maxMb = config('dmeas.uploads.max_size_kb') / 1024;

        return [
            'media.max' => "You can attach up to {$maxFiles} photos or videos.",
            'media.*.mimes' => ':attribute is not a JPG, PNG or MP4 file.',
            'media.*.max' => ":attribute is larger than {$maxMb} MB.",
            'media.*.uploaded' => ":attribute could not be uploaded. Files must be {$maxMb} MB or smaller.",
            'disaster_type_id.required' => 'Choose what kind of disaster it is.',
            'severity.required' => 'Choose how serious it is.',
            'description.required' => 'Describe what is happening.',
            'description.min' => 'Please write at least 10 characters, so officers understand what is happening.',
            'location_note.required_without' => 'Your location was not shared. Write the nearest road or landmark so officers can find the place.',
            'location_note.required' => 'Your location is only rough. Write the nearest road or landmark so officers can find the place.',
            ...$this->homeLocationMessages(),
        ];
    }

    /** Name each file in error messages by its own name, for example "flood.jpg is larger than 20 MB". */
    public function attributes(): array
    {
        $names = [];

        foreach ((array) $this->file('media', []) as $i => $file) {
            $names["media.{$i}"] = $file->getClientOriginalName();
        }

        return $names;
    }

    /** Where the position came from. No latitude means the district centre is used. */
    public function locationSource(): LocationSource
    {
        if (! $this->filled('latitude')) {
            return LocationSource::DistrictCentre;
        }

        // Without JavaScript nothing fills location_source, so the numbers were typed by hand.
        return LocationSource::tryFrom((string) $this->input('location_source')) ?? LocationSource::Typed;
    }

    /** The device's accuracy in metres. Only a device position has one. */
    public function locationAccuracy(): ?int
    {
        return $this->locationSource() === LocationSource::Gps && $this->filled('location_accuracy')
            ? (int) $this->input('location_accuracy')
            : null;
    }

    /** A device position less accurate than the limit in config/dmeas.php. */
    private function isRoughLocation(): bool
    {
        return $this->locationAccuracy() > config('dmeas.rough_location_m');
    }
}
