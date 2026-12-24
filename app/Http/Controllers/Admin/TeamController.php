<?php

namespace App\Http\Controllers\Admin;

use App\Enums\TeamStatus;
use App\Events\MapChanged;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\TeamRequest;
use App\Models\ActivityLog;
use App\Models\Department;
use App\Models\ResponseTeam;
use Illuminate\Http\RedirectResponse;

/** Adding, renaming and removing response teams (C07, FR-33): admins only. */
class TeamController extends Controller
{
    public function store(TeamRequest $request, Department $department): RedirectResponse
    {
        $team = $department->responseTeams()->create([
            'name' => $request->validated('name'),
            'status' => TeamStatus::Available,
            'latitude' => $request->validated('latitude'),
            'longitude' => $request->validated('longitude'),
            // A base location, not a live position: no "updated" time until someone moves it.
            'location_updated_at' => null,
        ]);
        ActivityLog::record('team.created', "Added team {$team->name} to {$department->code}", $team);
        MapChanged::dispatch('teams'); // the new team appears on officers' maps (FR-48)

        return redirect()->route('admin.departments.edit', $department)->with('status', "{$team->name} added. It is available to send now.");
    }

    public function update(TeamRequest $request, ResponseTeam $team): RedirectResponse
    {
        $oldName = $team->name;
        $team->update(['name' => $request->validated('name')]);
        ActivityLog::record('team.renamed', "Renamed team {$oldName} to {$team->name}", $team);
        MapChanged::dispatch('teams');

        return redirect()->route('admin.departments.edit', $team->department_id)->with('status', "Team renamed to {$team->name}.");
    }

    public function destroy(ResponseTeam $team): RedirectResponse
    {
        // Checked again here, not only by hiding the button: a page can be out of date.
        if ($reason = $team->removalBlocker()) {
            return redirect()->route('admin.departments.edit', $team->department_id)
                ->with('error', "{$team->name} can't be removed. {$reason}");
        }

        $team->delete();
        ActivityLog::record('team.removed', "Removed team {$team->name} from department #{$team->department_id}");
        MapChanged::dispatch('teams');

        return redirect()->route('admin.departments.edit', $team->department_id)->with('status', "{$team->name} removed.");
    }
}
