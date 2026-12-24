<?php

namespace App\Http\Controllers;

use App\Enums\IncidentStatus;
use App\Http\Requests\Incidents\UpdateStageRequest;
use App\Models\Incident;
use Illuminate\Http\RedirectResponse;

/** Officers moving an incident through its stages (C08, FR-41 to FR-43). */
class StageController extends Controller
{
    /** The "Update the stage" form. UpdateStageRequest checks who may and which stage can come next. */
    public function update(UpdateStageRequest $request, Incident $incident): RedirectResponse
    {
        $seen = IncidentStatus::from($request->validated('from'));
        $next = IncidentStatus::from($request->validated('status'));
        $teamsWorking = $incident->dispatches()->ongoing()->count();

        if (! $incident->changeStage($seen, $next, $request->user(), $request->validated('note'))) {
            return redirect()->route('incidents.show', $incident)->with('warning',
                "Another officer has just moved this incident to {$incident->status->label()}. Check the page and choose again.");
        }

        $message = "Incident #{$incident->id} is now {$next->label()}.";
        if ($next === IncidentStatus::Closed && $teamsWorking > 0) {
            $message .= ' '.($teamsWorking === 1 ? 'Its team is' : "Its {$teamsWorking} teams are").' released.';
        }

        return redirect()->route('incidents.show', $incident)->with('status', $message);
    }
}
