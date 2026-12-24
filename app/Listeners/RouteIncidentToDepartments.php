<?php

namespace App\Listeners;

use App\Events\IncidentVerified;

/**
 * The first listener on IncidentVerified (Part 6, FR-31).
 * Laravel finds it by itself: it lives in app/Listeners and its handle() method
 * asks for an IncidentVerified event.
 *
 * It runs in the same request, straight after the verify transaction is saved,
 * so the officer's "verified" message can already name the departments.
 */
class RouteIncidentToDepartments
{
    public function handle(IncidentVerified $event): void
    {
        $event->incident->routeToDepartments();
    }
}
