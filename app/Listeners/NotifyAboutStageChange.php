<?php

namespace App\Listeners;

use App\Enums\IncidentStatus;
use App\Events\IncidentStatusChanged;
use App\Models\User;
use App\Notifications\IncidentStageUpdate;
use Illuminate\Support\Facades\Notification;

/**
 * Tell people when an incident's stage changes (FR-29): the person who reported it, and the
 * people whose home is near it. Nobody is told about a change they made themselves.
 */
class NotifyAboutStageChange
{
    public function handle(IncidentStatusChanged $event): void
    {
        $incident = $event->incident->fresh(['disasterType', 'reporter']);
        // The change that just happened. reorder() matters: the relation sorts oldest first, and
        // without it this would find the very first record, made when the report was sent.
        $latest = $incident->statusUpdates()->reorder('status_update_id', 'desc')->first();
        $actorId = $latest?->updated_by;

        $reporter = $incident->reporter;
        if ($reporter && $reporter->is_active && $reporter->id !== $actorId) {
            $reporter->notify(new IncidentStageUpdate($incident, true, $latest?->note));
        }

        // Nearby people: not when it was just verified (the alert itself tells them)
        // or rejected (they were never alerted).
        if ($event->from === IncidentStatus::Reported) {
            return;
        }

        $nearby = User::active()
            ->withinKm((float) $incident->latitude, (float) $incident->longitude, (float) $incident->disasterType->alert_radius_km)
            ->whereKeyNot(array_filter([$reporter?->id, $actorId]))
            ->get();

        Notification::send($nearby, new IncidentStageUpdate($incident, false));
    }
}
