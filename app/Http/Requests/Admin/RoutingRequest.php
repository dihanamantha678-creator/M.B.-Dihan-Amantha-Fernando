<?php

namespace App\Http\Requests\Admin;

use App\Models\DisasterType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Collection;

/**
 * The routing grid (FR-31, FR-33): for each disaster type, the departments that receive it.
 * The form sends rules[typeId][] = departmentId for every ticked box.
 */
class RoutingRequest extends FormRequest
{
    private ?Collection $types = null;

    public function authorize(): bool
    {
        return true;
    }

    /** @return Collection<int, DisasterType> */
    public function disasterTypes(): Collection
    {
        return $this->types ??= DisasterType::orderBy('name')->get();
    }

    public function rules(): array
    {
        $rules = ['rules' => ['required', 'array']];

        // One rule per disaster type: an empty row would leave that type with nobody to send it to.
        foreach ($this->disasterTypes() as $type) {
            $rules["rules.{$type->id}"] = ['required', 'array'];
            $rules["rules.{$type->id}.*"] = ['integer', 'distinct', 'exists:departments,department_id'];
        }

        return $rules;
    }

    public function messages(): array
    {
        $messages = ['rules.required' => 'Tick at least one department for each disaster type.'];

        foreach ($this->disasterTypes() as $type) {
            $messages["rules.{$type->id}.required"] = "Tick at least one department for {$type->name}.";
        }

        return $messages;
    }
}
