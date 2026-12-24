<?php

namespace Database\Seeders;

use App\Models\Announcement;
use App\Models\Department;
use App\Models\Incident;
use App\Models\IncidentShare;
use App\Models\Message;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Sample announcements (FR-61), a shared incident (FR-64) and incident messages (FR-60). */
class CommunicationSeeder extends Seeder
{
    /** In a thread below, this stands for a responder from the first team sent to that incident. */
    private const TEAM = 'team';

    public function run(): void
    {
        $user = fn (string $email) => User::where('email', $email)->firstOrFail();

        // Announcements come from government officers and admins only (FR-61).
        Announcement::forceCreate([
            'user_id' => $user('gov.officer@dmeas.test')->id, 'department_id' => null,
            'title' => 'Heavy rain warning for the Western Province',
            'body' => 'The Meteorology Department expects heavy rain over the next 48 hours. All departments should keep teams on standby.',
            'created_at' => now()->subHours(8), 'updated_at' => now()->subHours(8),
        ]);
        Announcement::forceCreate([
            'user_id' => $user('admin@dmeas.test')->id, 'department_id' => Department::where('code', 'LOCALGOV')->value('department_id'),
            'title' => 'Shelter capacity check',
            'body' => 'Please confirm free space at all Colombo shelters by 6 pm today.',
            'created_at' => now()->subHours(3), 'updated_at' => now()->subHours(3),
        ]);

        // The flood was routed to DMC, Local Government, Police and Health. The DMC officer shares it
        // with Fire and Rescue for a boat crew (FR-64). Before the threads, so Fire may write there.
        $this->share('Near the Kolonnawa canal', 'FIRE', $user('dmc.officer@dmeas.test'),
            'Houses near the canal are cut off by the water. Can Fire and Rescue send a boat crew?', 30);

        // [sender, message, minutes ago]. The incidents seeder picks the teams at random, so a
        // responder is chosen from whichever team was really sent.
        $threads = [
            'Near the Kolonnawa canal' => [
                ['dmc.officer@dmeas.test', 'DMC team on site. Water is still rising near the canal.', 45],
                ['police.officer@dmeas.test', 'Police have closed the canal road to traffic.', 35],
                ['fire.officer@dmeas.test', 'Fire and Rescue can send a boat crew. Tell us which lanes are cut off.', 25],
                ['localgov.officer@dmeas.test', '42 families moved to the Kolonnawa Temple Shelter.', 20],
            ],
            'Pettah market, 2nd Cross Street' => [
                ['gov.officer@dmeas.test', 'Two shops on 2nd Cross Street are on fire. Please keep the road clear for the crews.', 25],
                ['fire.officer@dmeas.test', 'Fire and Rescue is watching this one. Tell us at once if it spreads to the next block.', 18],
                [self::TEAM, 'On scene. Fire in two shops, nobody trapped so far.', 10],
            ],
        ];

        foreach ($threads as $note => $messages) {
            $incident = Incident::where('location_note', $note)->first();
            if (! $incident) {
                continue;
            }

            foreach ($messages as [$who, $body, $minutesAgo]) {
                $sender = $who === self::TEAM ? $this->responderSentTo($incident) : $user($who);

                // Only people who may really write in this thread (IncidentPolicy::postMessage).
                if (! $sender || Gate::forUser($sender)->denies('postMessage', $incident)) {
                    continue;
                }

                Message::forceCreate([
                    'incident_id' => $incident->id,
                    'user_id' => $sender->id,
                    'body' => $body,
                    'created_at' => now()->subMinutes($minutesAgo),
                    'updated_at' => now()->subMinutes($minutesAgo),
                ]);
            }
        }
    }

    /**
     * Share an incident with one more department, as Incident::shareWith() does, but without the
     * live messages and notifications: nobody is online while the database is being filled.
     */
    private function share(string $note, string $code, User $by, string $why, int $minutesAgo): void
    {
        $incident = Incident::where('location_note', $note)->first();
        $department = Department::where('code', $code)->first();

        // Only someone who may really share it (IncidentPolicy::share), with a department not on it yet.
        if (! $incident || ! $department || Gate::forUser($by)->denies('share', $incident)
            || $incident->departments()->whereKey($department->id)->exists()) {
            return;
        }

        $at = now()->subMinutes($minutesAgo);
        DB::table('department_incident')->insert([
            'department_id' => $department->id, 'incident_id' => $incident->id, 'created_at' => $at, 'updated_at' => $at,
        ]);
        IncidentShare::forceCreate([
            'incident_id' => $incident->id, 'department_id' => $department->id, 'shared_by' => $by->id,
            'note' => $why, 'created_at' => $at, 'updated_at' => $at,
        ]);
    }

    /** A responder from the first team sent to the incident, if a team was sent. */
    private function responderSentTo(Incident $incident): ?User
    {
        $teamIds = $incident->dispatches()->orderBy('dispatch_id')->pluck('response_team_id');

        return User::whereIn('response_team_id', $teamIds)->orderBy('user_id')->first();
    }
}
