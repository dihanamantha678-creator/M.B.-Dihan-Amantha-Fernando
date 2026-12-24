<?php

namespace App\Http\Controllers;

use App\Http\Requests\Dispatch\UpdateTeamLocationRequest;
use App\Models\ResponseTeam;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** A department's response teams (C07, FR-36, FR-37). */
class TeamController extends Controller
{
    /** The Teams page: department officers only (role:department_officer on the route). */
    public function index(Request $request): View
    {
        $department = $request->user()->department;

        return view('department.teams', [
            'department' => $department,
            'teams' => $department
                ? $department->responseTeams()
                    ->with(['currentDispatch.incident.disasterType', 'members' => fn ($q) => $q->orderBy('name')])
                    ->orderBy('name')
                    ->get()
                : collect(),
        ]);
    }

    /** Save a team's current position (FR-37). UpdateTeamLocationRequest checks who may. */
    public function updateLocation(UpdateTeamLocationRequest $request, ResponseTeam $team): RedirectResponse
    {
        $team->updateLocation((float) $request->validated('latitude'), (float) $request->validated('longitude'));

        return back()->with('status', "Location saved for {$team->name}.");
    }
}
