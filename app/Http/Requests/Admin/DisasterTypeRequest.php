<?php

namespace App\Http\Requests\Admin;

use App\Models\DisasterType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Collection;

/**
 * Alert settings (FR-21, FR-22, FR-23): each disaster type's alert radius and safety advice.
 * The form sends types[typeId][alert_radius_km] and types[typeId][safety_instructions].
 */
class DisasterTypeRequest extends FormRequest
{
    private ?Collection $types = null;

    public function authorize(): bool
    {
        return true; // admins only: role:admin on the route
    }

    /** @return Collection<int, DisasterType> */
    public function disasterTypes(): Collection
    {
        return $this->types ??= DisasterType::orderBy('name')->get();
    }

    public function rules(): array
    {
        $rules = ['types' => ['required', 'array']];

        foreach ($this->disasterTypes() as $type) {
            // 0.5 km is about one street; 50 km covers a whole district.
            $rules["types.{$type->id}.alert_radius_km"] = ['required', 'numeric', 'between:0.5,50'];
            $rules["types.{$type->id}.safety_instructions"] = ['required', 'string', 'max:500'];
        }

        return $rules;
    }

    public function messages(): array
    {
        $messages = [];

        foreach ($this->disasterTypes() as $type) {
            $messages["types.{$type->id}.alert_radius_km.required"] = "Enter the alert radius for {$type->name}.";
            $messages["types.{$type->id}.alert_radius_km.numeric"] = "The alert radius for {$type->name} must be a number of km.";
            $messages["types.{$type->id}.alert_radius_km.between"] = "The alert radius for {$type->name} must be between 0.5 and 50 km.";
            $messages["types.{$type->id}.safety_instructions.required"] = "Write the safety advice for {$type->name}.";
            $messages["types.{$type->id}.safety_instructions.max"] = "Keep the safety advice for {$type->name} under 500 characters.";
        }

        return $messages;
    }
}
