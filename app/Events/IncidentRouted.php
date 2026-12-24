<?php

namespace App\Events;

use App\Models\Incident;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * An incident was sent to departments (FR-31). Sent live to each of those
 * departments (channel departments.{id}), so their officers see it arrive (FR-34).
 * Like every live message, it carries ids and counts only.
 */
class IncidentRouted implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /** @param array<int, int> $departmentIds */
    public function __construct(public Incident $incident, public array $departmentIds) {}

    /** @return array<int, PrivateChannel> */
    public function broadcastOn(): array
    {
        return array_map(fn (int $id) => new PrivateChannel("departments.{$id}"), $this->departmentIds);
    }

    public function broadcastAs(): string
    {
        return 'incident.routed';
    }

    public function broadcastWith(): array
    {
        return [
            'id' => $this->incident->id,
            'severity' => $this->incident->severity->value,
            'department_waiting' => Incident::waitingCountsFor($this->departmentIds),
        ];
    }
}
