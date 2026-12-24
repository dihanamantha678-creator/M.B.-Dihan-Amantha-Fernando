<?php

namespace App\Exceptions;

use App\Models\Incident;
use App\Models\ResponseTeam;
use RuntimeException;

/**
 * Teams could not be sent (FR-35, FR-36). Thrown by Incident::dispatchTeams()
 * inside its transaction, so nothing at all is saved. The message is written
 * for the officer and shown on the incident page.
 */
class DispatchRefused extends RuntimeException
{
    /** A chosen team was sent somewhere else after the officer opened the page. */
    public static function teamBusy(ResponseTeam $team): self
    {
        $where = $team->currentDispatch ? " It is at incident #{$team->currentDispatch->incident_id}." : '';

        return new self("{$team->name} is no longer available.{$where} Nothing was sent. Choose again.");
    }

    /** The incident is not waiting for teams: not verified yet, or already closed. */
    public static function incidentNotOpen(Incident $incident): self
    {
        return new self("Incident #{$incident->id} is {$incident->status->label()}, so teams can't be sent to it now.");
    }
}
