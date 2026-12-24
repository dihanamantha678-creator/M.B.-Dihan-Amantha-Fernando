<?php

namespace App\Notifications;

use App\Enums\IncidentStatus;
use App\Models\Incident;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Str;

/**
 * An incident's stage changed (FR-29). Sent to the person who reported it and to people whose
 * home is near it, by every route in DeliveredEverywhere, so they hear about it even when they
 * are not on the site.
 */
class IncidentStageUpdate extends DeliveredEverywhere
{
    /**
     * The stage when the change happened. Email and push are sent a little later, through the
     * queue; by then the incident may have moved on again, so they use this, not the incident's
     * current stage.
     */
    public IncidentStatus $status;

    /**
     * @param  bool  $forReporter  true: worded for the person who sent the report
     * @param  string|null  $note  the officer's note, such as the reason for rejecting
     */
    public function __construct(public Incident $incident, public bool $forReporter, public ?string $note = null)
    {
        parent::__construct();
        $this->status = $incident->status;
    }

    protected function kind(): string
    {
        return 'update';
    }

    public function toArray(object $notifiable): array
    {
        $incident = $this->incident->loadMissing('disasterType');

        return [
            'incident_id' => $incident->id,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'for_reporter' => $this->forReporter,
            'title' => $this->forReporter ? "Your report #{$incident->id}" : "{$incident->disasterType->name} near your home",
            'message' => $this->forReporter ? $this->reporterMessage() : $this->nearbyMessage(),
        ];
    }

    protected function summary(object $notifiable): array
    {
        $data = $this->toArray($notifiable);

        return [
            'title' => $data['title'],
            'line' => $data['message'],
            // A reporter can open their own report; a neighbour can't, so theirs opens the Alerts page.
            'url' => $this->forReporter ? route('incidents.show', $data['incident_id']) : route('alerts.index'),
            'incident' => $data['incident_id'],
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $data = $this->toArray($notifiable);

        $mail = (new MailMessage)
            ->subject("DMEAS update: {$data['title']} ({$data['status_label']})")
            ->greeting("Hello {$notifiable->name},")
            ->line($data['message']);

        return $this->forReporter
            ? $mail->action('Open your report', route('incidents.show', $data['incident_id']))
            : $mail->action('See your alerts', route('alerts.index'))
                ->line('You get this because your home location in DMEAS is near this incident. You can change it on your profile page.');
    }

    public function toSms(object $notifiable): string
    {
        $data = $this->toArray($notifiable);

        return Str::limit("DMEAS UPDATE: {$data['title']}. {$data['message']}", 157);
    }

    private function reporterMessage(): string
    {
        return match ($this->status) {
            IncidentStatus::UnderInvestigation => 'It was verified by a government officer and sent to the departments that handle it.',
            IncidentStatus::Rejected => 'It was not accepted.'.($this->note ? " Reason: {$this->note}" : ''),
            IncidentStatus::ResponseDispatched => 'Help is on the way: a response team has been sent.',
            IncidentStatus::Closed => 'It is closed: the situation is resolved.',
            default => "It is now {$this->status->label()}.",
        };
    }

    private function nearbyMessage(): string
    {
        $place = $this->incident->placeName();

        return $this->status === IncidentStatus::Closed
            ? "The incident at {$place} is resolved and closed."
            : "The incident at {$place} is now {$this->status->label()}.";
    }
}
