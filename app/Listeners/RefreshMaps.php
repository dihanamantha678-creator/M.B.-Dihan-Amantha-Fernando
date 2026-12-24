<?php

namespace App\Listeners;

use App\Events\IncidentReported;
use App\Events\IncidentStatusChanged;
use App\Events\MapChanged;
use App\Events\TeamsChanged;

/**
 * Tells every open map that it is out of date (8.3): when a report comes in, when an incident
 * changes stage (verified, team sent, closed, rejected), and when a team is sent, freed or moved.
 * Laravel finds this listener by itself, from the events in handle().
 */
class RefreshMaps
{
    public function handle(IncidentReported|IncidentStatusChanged|TeamsChanged $event): void
    {
        MapChanged::dispatch($event instanceof TeamsChanged ? 'teams' : 'incidents');
    }
}
