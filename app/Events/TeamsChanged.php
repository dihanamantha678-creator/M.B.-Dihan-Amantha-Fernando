<?php

namespace App\Events;

use App\Models\ResponseTeam;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Support\Collection;

/**
 * Teams were sent to an incident, released from it, or moved (FR-35 to FR-38).
 * Sent live to:
 *  - teams.{id}: the team's own responders (their dashboard shows the new job),
 *  - departments.{id}: the team's department officers (Teams page, dashboard),
 *  - incidents.{id}: everyone with the incident page open (the "Response teams" list).
 * Like every live message it says what changed, not the details: pages fetch those.
 */
class TeamsChanged implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets;

    /** @var array<int, int> */
    public array $teamIds;

    /** @var array<int, int> */
    public array $departmentIds;

    /** @var array<int, string> */
    public array $teamNames;

    /**
     * @param  string  $action  'sent', 'released' or 'moved'
     * @param  Collection<int, ResponseTeam>  $teams
     */
    public function __construct(public string $action, Collection $teams, public ?int $incidentId = null)
    {
        // Plain values, not models: the queue stores exactly what happened, as it was.
        $this->teamIds = $teams->pluck('id')->all();
        $this->departmentIds = $teams->pluck('department_id')->unique()->values()->all();
        $this->teamNames = $teams->pluck('name')->all();
    }

    /** @return array<int, PrivateChannel> */
    public function broadcastOn(): array
    {
        $channels = [
            ...array_map(fn (int $id) => new PrivateChannel("teams.{$id}"), $this->teamIds),
            ...array_map(fn (int $id) => new PrivateChannel("departments.{$id}"), $this->departmentIds),
        ];

        if ($this->incidentId) {
            $channels[] = new PrivateChannel("incidents.{$this->incidentId}");
        }

        return $channels;
    }

    public function broadcastAs(): string
    {
        return 'teams.changed';
    }

    public function broadcastWith(): array
    {
        return [
            'action' => $this->action,
            'incident' => $this->incidentId,
            'teams' => $this->teamNames,
        ];
    }
}
