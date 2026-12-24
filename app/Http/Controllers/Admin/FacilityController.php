<?php

namespace App\Http\Controllers\Admin;

use App\Enums\FacilityType;
use App\Events\MapChanged;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\FacilityRequest;
use App\Models\ActivityLog;
use App\Models\Department;
use App\Models\Facility;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Adding, editing and removing shelters and hospitals (C09, FR-49): admins only.
 * Every change is logged, and every open map redraws its places (MapChanged).
 */
class FacilityController extends Controller
{
    public function create(Request $request): View
    {
        // "Add a hospital" can open the form with Hospital already chosen.
        $type = FacilityType::tryFrom((string) $request->query('type')) ?? FacilityType::Shelter;

        return view('admin.facilities.create', ['facility' => new Facility(['type' => $type]), 'departments' => $this->departments()]);
    }

    public function store(FacilityRequest $request): RedirectResponse
    {
        $facility = Facility::create($request->facilityAttributes());
        ActivityLog::record('facility.created', "Added {$facility->type->label()} {$facility->name}", $facility);
        MapChanged::dispatch('places');

        return redirect()->route('admin.places.index')->with('status', "{$facility->name} added. It is on the map now.");
    }

    public function edit(Facility $facility): View
    {
        return view('admin.facilities.edit', ['facility' => $facility, 'departments' => $this->departments()]);
    }

    public function update(FacilityRequest $request, Facility $facility): RedirectResponse
    {
        $facility->update($request->facilityAttributes());
        ActivityLog::record('facility.updated', "Updated {$facility->type->label()} {$facility->name}", $facility);
        MapChanged::dispatch('places');

        return redirect()->route('admin.places.index')->with('status', "{$facility->name} saved.");
    }

    public function destroy(Facility $facility): RedirectResponse
    {
        // Routes that ended here keep their line: only their "ends at" link is cleared (nullOnDelete).
        $facility->delete();
        ActivityLog::record('facility.removed', "Removed {$facility->type->label()} {$facility->name}");
        MapChanged::dispatch('places');

        return redirect()->route('admin.places.index')->with('status', "{$facility->name} removed from the map.");
    }

    /** The departments a shelter or hospital can be run by, for the form. */
    private function departments(): Collection
    {
        return Department::orderBy('name')->get(['department_id', 'name']);
    }
}
