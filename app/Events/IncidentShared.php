<?php

namespace App\Events;

use App\Models\Department;
use App\Models\Incident;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * An incident was shared with one more department (FR-64). Sent live to everyone who has the
 * report page open (channel incidents.{id}), so the "Sent to" line and the share form update.
 * The new department's own list hears IncidentRouted instead, like any incident sent to it.
 */
class IncidentShared implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public Incident $incident, public Department $department) {}

    /** @return array<int, PrivateChannel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel("incidents.{$this->incident->id}")];
    }

    /** The name the browser listens for: .incident.shared */
    public function broadcastAs(): string
    {
        return 'incident.shared';
    }

    /** The department's name is already shown to everyone who can open the report. */
    public function broadcastWith(): array
    {
        return ['id' => $this->incident->id, 'department' => $this->department->name];
    }
}
