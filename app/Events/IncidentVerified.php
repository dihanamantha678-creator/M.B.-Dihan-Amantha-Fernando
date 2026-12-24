<?php

namespace App\Events;

use App\Models\Incident;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Fired when a report is verified, by a government officer (FR-17) or automatically (FR-18).
 * Nothing listens yet. Later parts add listeners: routing to departments (C07, FR-31)
 * and alerts to people nearby (C05, FR-20).
 * ShouldDispatchAfterCommit: listeners run only after the database transaction is saved.
 */
class IncidentVerified implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public Incident $incident) {}
}
