<?php

namespace App\Http\Requests\Admin;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Add or edit an evacuation route (FR-49). Only admins reach it (role:admin on the routes).
 *
 * The route's line comes from a box of points, one "latitude, longitude" per line, from the
 * danger side to the safe end. Clicking the map fills the same box, so it works with a mouse,
 * with a keyboard, and without JavaScript.
 */
class EvacuationRouteRequest extends FormRequest
{
    /** More than enough for a road route a few km long; it keeps the saved line small. */
    public const MAX_POINTS = 1000;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150', Rule::unique('evacuation_routes', 'name')->ignore($this->route('evacuationRoute'))],
            'district' => ['required', Rule::in(array_keys(config('dmeas.districts')))],
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'department_id')],
            'facility_id' => ['nullable', 'integer', Rule::exists('facilities', 'facility_id')],
            'description' => ['nullable', 'string', 'max:500'],
            'points' => ['required', 'string', function (string $attribute, mixed $value, Closure $fail) {
                foreach (self::parse((string) $value)['problems'] as $problem) {
                    $fail($problem);
                }
            }],
        ];
    }

    public function messages(): array
    {
        return [
            'name.unique' => 'There is already a route with this name.',
            'district.in' => 'Choose a district from the list.',
            'department_id.exists' => 'Choose a department from the list.',
            'department_id.integer' => 'Choose a department from the list.',
            'facility_id.exists' => 'Choose a shelter or hospital from the list.',
            'facility_id.integer' => 'Choose a shelter or hospital from the list.',
            'points.required' => 'Add the route\'s points: click the map, or type one "latitude, longitude" per line.',
        ];
    }

    /** The fields to save, with the box of points turned into the route's line. */
    public function routeAttributes(): array
    {
        return [
            ...$this->safe()->only(['name', 'district', 'department_id', 'facility_id', 'description']),
            'path' => self::parse((string) $this->input('points'))['points'],
        ];
    }

    /** The other way round, for the edit form: one "latitude, longitude" per line. */
    public static function pointsText(array $path): string
    {
        return collect($path)->map(fn (array $point) => (float) $point[0].', '.(float) $point[1])->join("\n");
    }

    /**
     * Reads the box: each line is "6.9271, 79.8612" (a space instead of the comma also works).
     * Blank lines are skipped. Problems name the line, so the admin can find it.
     *
     * @return array{points: array<int, array{0: float, 1: float}>, problems: array<int, string>}
     */
    public static function parse(string $text): array
    {
        $points = [];
        $problems = [];

        foreach (preg_split('/\R/', $text) as $index => $line) {
            if (trim($line) === '') {
                continue;
            }
            $number = $index + 1;

            if (! preg_match('/^\s*(-?\d+(?:\.\d+)?)\s*[,\s]\s*(-?\d+(?:\.\d+)?)\s*$/', $line, $match)) {
                $problems[] = "Line {$number} isn't a point. Write it as latitude, longitude, for example 6.9271, 79.8612.";
            } elseif ($match[1] < 5.8 || $match[1] > 9.9 || $match[2] < 79.5 || $match[2] > 82.0) {
                $problems[] = "Line {$number} is outside Sri Lanka. Check that the latitude comes first.";
            } else {
                $points[] = [round((float) $match[1], 6), round((float) $match[2], 6)];
            }
        }

        if ($problems === [] && count($points) < 2) {
            $problems[] = 'A route needs at least 2 points: where it starts and its safe end.';
        }
        if (count($points) > self::MAX_POINTS) {
            $problems[] = 'A route can have at most '.self::MAX_POINTS.' points.';
        }

        // Three are enough to show what is wrong; a hundred would hide the form.
        if (count($problems) > 3) {
            $problems = [...array_slice($problems, 0, 3), 'And '.(count($problems) - 3).' more lines like these.'];
        }

        return ['points' => $points, 'problems' => $problems];
    }
}
