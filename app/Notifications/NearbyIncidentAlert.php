<?php

namespace App\Notifications;

use App\Models\Alert;
use App\Support\Distance;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Str;

/**
 * The alert one person gets when a verified incident is near their home (C05, C06, FR-20 to FR-26).
 * How it travels (inbox first, then live, SMS, email and push) is in DeliveredEverywhere.
 */
class NearbyIncidentAlert extends DeliveredEverywhere
{
    public function __construct(public Alert $alert)
    {
        parent::__construct();
    }

    protected function kind(): string
    {
        return 'alert';
    }

    /** What the person's inbox keeps (FR-23): a copy, so it stays the same if the incident changes later. */
    public function toArray(object $notifiable): array
    {
        $incident = $this->alert->incident()->with('disasterType')->first();
        $km = $notifiable->hasCoordinates()
            ? round(Distance::km((float) $notifiable->latitude, (float) $notifiable->longitude, (float) $incident->latitude, (float) $incident->longitude), 1)
            : null;

        return [
            'alert_id' => $this->alert->id,
            'incident_id' => $incident->id,
            'title' => "{$incident->disasterType->name} near your home",
            'disaster_type' => $incident->disasterType->name,
            'severity' => $incident->severity->value,
            'severity_label' => $incident->severity->label(),
            'place' => $incident->placeName(),
            'latitude' => (float) $incident->latitude,
            'longitude' => (float) $incident->longitude,
            'distance_km' => $km,
            'message' => $this->alert->message,
            'safety_instructions' => $this->alert->safety_instructions,
            'sms_to' => $notifiable->phone ?: null,
        ];
    }

    protected function summary(object $notifiable): array
    {
        $data = $this->toArray($notifiable);
        $away = $data['distance_km'] !== null ? ', '.Distance::text($data['distance_km']).' from your home' : '';

        return [
            'title' => $data['title'],
            'line' => "{$data['place']}{$away}. {$data['safety_instructions']}",
            'url' => route('alerts.index'),
            'incident' => $data['incident_id'],
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $data = $this->toArray($notifiable);
        $away = $data['distance_km'] !== null ? ', about '.Distance::text($data['distance_km']).' from your home' : '';

        return (new MailMessage)
            ->error() // a red button: this is a warning
            ->subject("DMEAS alert: {$data['title']}")
            ->greeting("Hello {$notifiable->name},")
            ->line("A {$data['disaster_type']} has been verified at {$data['place']}{$away}.")
            ->line("Severity: {$data['severity']} ({$data['severity_label']}).")
            ->line("What to do: {$data['safety_instructions']}")
            ->action('See your alerts', route('alerts.index'))
            ->line('You get this because your home location in DMEAS is inside the alert area. You can change it on your profile page.');
    }

    public function toSms(object $notifiable): string
    {
        $data = $this->toArray($notifiable);
        $away = $data['distance_km'] !== null ? ' ('.Distance::text($data['distance_km']).')' : '';

        return Str::limit("DMEAS ALERT: {$data['disaster_type']} near you, {$data['place']}{$away}. {$data['safety_instructions']}", 157);
    }
}
