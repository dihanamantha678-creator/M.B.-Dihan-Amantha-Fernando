<?php

namespace App\Events;

use App\Enums\IncidentStatus;
use App\Models\Incident;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * An incident moved to a new stage. Sent live (Part 5) to:
 * - everyone who has the report page open: channel incidents.{id} (FR-44)
 * - government officers, when the report left the queue: channel verification
 *
 * ShouldBroadcast: Laravel puts the sending on the queue, so a stopped Reverb
 * server never breaks the officer's request. The message carries no personal
 * details: each page asks the server for its new content, with its own login.
 */
class IncidentStatusChanged implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public Incident $incident, public IncidentStatus $from) {}

    /** @return array<int, PrivateChannel> */
    public function broadcastOn(): array
    {
        $channels = [new PrivateChannel("incidents.{$this->incident->id}")];

        if ($this->from === IncidentStatus::Reported) {
            $channels[] = new PrivateChannel('verification');
        }

        // The departments working on it (Part 6): their incident lists and navbar counts.
        foreach ($this->incident->departments()->pluck('departments.department_id') as $departmentId) {
            $channels[] = new PrivateChannel("departments.{$departmentId}");
        }

        return $channels;
    }

    /** The name the browser listens for: .status.changed */
    public function broadcastAs(): string
    {
        return 'status.changed';
    }

    /** What is sent: ids and labels only. */
    public function broadcastWith(): array
    {
        return [
            'id' => $this->incident->id,
            'status' => $this->incident->status->value,
            'label' => $this->incident->status->label(),
            'waiting' => Incident::awaitingVerification()->count(),
            'department_waiting' => Incident::waitingCountsFor($this->incident->departments()->pluck('departments.department_id')->all()),
        ];
    }
}
