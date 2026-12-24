<?php

namespace App\Notifications;

use App\Models\IncidentShare;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Str;

/**
 * An incident was shared with the person's department (FR-64). Sent to that department's officers,
 * who decide which teams to send. Every route, text message too: like an alert, it asks for help,
 * and it is rare, so a text reaches an officer who is away from the computer.
 */
class IncidentSharedWithDepartment extends DeliveredEverywhere
{
    public function __construct(public IncidentShare $share)
    {
        parent::__construct();
    }

    protected function kind(): string
    {
        return 'shared';
    }

    public function toArray(object $notifiable): array
    {
        $share = $this->share->loadMissing(['sharer.department', 'sharer.responseTeam', 'department', 'incident.disasterType']);
        $incident = $share->incident;

        return [
            'incident_id' => $incident->id,
            'share_id' => $share->id,
            'title' => "Shared with your department: {$incident->disasterType->name} report #{$incident->id}",
            'sender' => $share->sharer?->name ?? 'An officer',
            'sender_work' => $share->sharer?->workLabel() ?? 'DMEAS',
            'department' => $share->department->name,
            'place' => $incident->placeName(),
            'note' => $share->note ? Str::limit(Str::squish($share->note), 200) : null,
        ];
    }

    protected function summary(object $notifiable): array
    {
        $data = $this->toArray($notifiable);

        return [
            'title' => $data['title'],
            'line' => trim("{$data['sender']} ({$data['sender_work']}) asked {$data['department']} to help at {$data['place']}. {$data['note']}"),
            'url' => route('incidents.show', $data['incident_id']),
            'incident' => $data['incident_id'],
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $data = $this->toArray($notifiable);
        $incident = $this->share->incident;

        $mail = (new MailMessage)
            ->subject("DMEAS: {$incident->disasterType->name} report #{$incident->id} shared with {$data['department']}")
            ->greeting("Hello {$notifiable->name},")
            ->line("{$data['sender']} ({$data['sender_work']}) shared report #{$incident->id}, {$incident->disasterType->name} {$incident->wherePhrase()}, with {$data['department']}.");

        if ($this->share->note) {
            $mail->line('Their note:');
            // One email line per line of the note: a mail line joins line breaks into spaces.
            foreach (preg_split('/\R/', $this->share->note) as $line) {
                if (trim($line) !== '') {
                    $mail->line($line);
                }
            }
        }

        return $mail
            ->action('Open the incident', route('incidents.show', $incident->id))
            ->line('It is now in your department\'s Incidents list, so you can send teams and write in its thread.');
    }

    public function toSms(object $notifiable): string
    {
        $data = $this->toArray($notifiable);
        $incident = $this->share->incident;

        return Str::limit("DMEAS: {$incident->disasterType->name} report #{$incident->id} {$incident->wherePhrase()} was shared with your department by {$data['sender']}. Open DMEAS to send a team.", 157);
    }
}
