<?php

namespace App\Listeners;

use App\Events\IncidentVerified;
use App\Models\Alert;

/**
 * When a report is verified, alert the people who live near it (FR-20).
 * Laravel finds this listener by itself, from the event in handle().
 */
class SendNearbyAlerts
{
    public function handle(IncidentVerified $event): void
    {
        Alert::issueFor($event->incident, $event->incident->verifier);
    }
}
