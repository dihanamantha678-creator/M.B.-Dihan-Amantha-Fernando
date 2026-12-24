<?php

namespace App\Notifications;

use App\Models\Message;
use App\Notifications\Channels\SimulatedSmsChannel;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Str;

/**
 * A new message in the thread of an incident the person is working on (FR-63). Saved in their
 * inbox and shown live, emailed and pushed, so it reaches them when they are not on the site.
 */
class IncidentMessagePosted extends DeliveredEverywhere
{
    public function __construct(public Message $message)
    {
        parent::__construct();
    }

    protected function kind(): string
    {
        return 'message';
    }

    /**
     * Every route except a text message: a busy thread would fill people's phones with texts.
     * Email and push still reach people who are not on the site.
     */
    public function via(object $notifiable): array
    {
        return array_values(array_diff(parent::via($notifiable), [SimulatedSmsChannel::class]));
    }

    public function toArray(object $notifiable): array
    {
        $message = $this->message->loadMissing(['sender.department', 'sender.responseTeam', 'incident.disasterType']);
        $incident = $message->incident;

        return [
            'incident_id' => $incident->id,
            'message_id' => $message->id,
            'title' => "New message: {$incident->disasterType->name} report #{$incident->id}",
            'sender' => $message->sender->name,
            'sender_work' => $message->sender->workLabel(),
            'place' => $incident->placeName(),
            'message' => Str::limit(Str::squish($message->body), 200),
        ];
    }

    protected function summary(object $notifiable): array
    {
        $data = $this->toArray($notifiable);

        return [
            'title' => $data['title'],
            'line' => "{$data['sender']}: {$data['message']}",
            'url' => route('incidents.show', $data['incident_id']).'#messages',
            'incident' => $data['incident_id'],
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $data = $this->toArray($notifiable);

        $mail = (new MailMessage)
            ->subject("DMEAS {$data['title']}")
            ->greeting("Hello {$notifiable->name},")
            ->line("{$data['sender']} ({$data['sender_work']}) wrote in the thread of report #{$data['incident_id']}, {$data['place']}:");

        // One email line per line of the message: a mail line joins line breaks into spaces.
        foreach (preg_split('/\R/', $this->message->body) as $line) {
            if (trim($line) !== '') {
                $mail->line($line);
            }
        }

        return $mail
            ->action('Open the thread', route('incidents.show', $data['incident_id']).'#messages')
            ->line('You get this because you are working on this incident.');
    }

    /** Required by DeliveredEverywhere, but via() leaves text messages out for thread messages. */
    public function toSms(object $notifiable): string
    {
        $data = $this->toArray($notifiable);

        return Str::limit("DMEAS MESSAGE on report #{$data['incident_id']}. {$data['sender']}: {$data['message']}", 157);
    }
}
