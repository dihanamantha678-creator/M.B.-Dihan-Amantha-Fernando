<?php

namespace App\Http\Controllers;

use App\Exceptions\DispatchRefused;
use App\Http\Requests\Dispatch\SendTeamsRequest;
use App\Models\Dispatch;
use App\Models\Incident;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

/** Sending response teams to an incident and releasing them (C07, FR-35, FR-36). */
class DispatchController extends Controller
{
    /** The "Send a team" form on the incident page. SendTeamsRequest checks who and which teams. */
    public function store(SendTeamsRequest $request, Incident $incident): RedirectResponse
    {
        try {
            $teams = $incident->dispatchTeams($request->validated('teams'), $request->user());
        } catch (DispatchRefused $e) {
            // Nothing was sent. The page reloads with every team's current state.
            return redirect()->route('incidents.show', $incident)->withErrors(['teams' => $e->getMessage()]);
        }

        $names = $teams->pluck('name')->join(', ', ' and ');
        $busy = $teams->count() === 1 ? 'It is' : 'They are';

        return redirect()->route('incidents.show', $incident)
            ->with('status', "Sent {$names}. {$busy} busy until released.");
    }

    /** The team has finished at this incident: make it available again (FR-36). */
    public function release(Dispatch $dispatch): RedirectResponse
    {
        // Asks DispatchPolicy::release(): officers of the team's department.
        Gate::authorize('release', $dispatch);

        $team = $dispatch->responseTeam->name;
        $message = $dispatch->release()
            ? "{$team} is released and available again."
            : "{$team} was already released.";

        return back()->with('status', $message);
    }
}
