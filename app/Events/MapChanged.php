<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * "Something on the map changed" (C09, 8.3). The message carries no details: every open map then
 * asks /map/data for a fresh copy with its own login, so each person still sees only what they
 * may (the same "notify, then fetch" idea as the rest of the live updates).
 *
 * Team moves go on their own channel, map.teams, so a civilian's map is not woken up every
 * time a crew moves: civilians don't see teams (FR-48).
 */
class MapChanged implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets;

    /** @param  string  $what  'incidents', 'teams' or 'places' */
    public function __construct(public string $what) {}

    /** @return array<int, PrivateChannel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel($this->what === 'teams' ? 'map.teams' : 'map')];
    }

    /** The name the browser listens for: .map.changed */
    public function broadcastAs(): string
    {
        return 'map.changed';
    }

    /** What is sent: only which part of the map changed. */
    public function broadcastWith(): array
    {
        return ['what' => $this->what];
    }
}
