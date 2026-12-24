<?php

namespace App\Notifications;

use App\Models\Announcement;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Str;

/**
 * A new announcement for the person's department or for all departments (FR-61). It travels
 * like an alert, by every route in DeliveredEverywhere, text message included: announcements
 * are rare and important, such as a heavy rain warning.
 */
class AnnouncementPosted extends DeliveredEverywhere
{
    public function __construct(public Announcement $announcement)
    {
        parent::__construct();
    }

    protected function kind(): string
    {
        return 'announcement';
    }

    public function toArray(object $notifiable): array
    {
        $announcement = $this->announcement->loadMissing(['sender', 'department']);

        return [
            'announcement_id' => $announcement->id,
            'title' => $announcement->title,
            'sender' => $announcement->sender->name,
            'sender_work' => $announcement->sender->workLabel(),
            'to' => $announcement->audienceLabel(),
            'message' => Str::limit(Str::squish($announcement->body), 200),
        ];
    }

    protected function summary(object $notifiable): array
    {
        $data = $this->toArray($notifiable);

        return [
            'title' => "Announcement: {$data['title']}",
            'line' => $data['message'],
            'url' => route('announcements.show', $data['announcement_id']),
            'incident' => null,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $data = $this->toArray($notifiable);

        $mail = (new MailMessage)
            ->subject("DMEAS announcement: {$data['title']}")
            ->greeting("Hello {$notifiable->name},")
            ->line("{$data['sender']} ({$data['sender_work']}) sent an announcement to {$this->to($data['to'])}:");

        // One email line per line of the announcement: a mail line joins line breaks into spaces.
        foreach (preg_split('/\R/', $this->announcement->body) as $line) {
            if (trim($line) !== '') {
                $mail->line($line);
            }
        }

        return $mail->action('Open the announcement', route('announcements.show', $data['announcement_id']));
    }

    public function toSms(object $notifiable): string
    {
        $data = $this->toArray($notifiable);

        return Str::limit("DMEAS ANNOUNCEMENT: {$data['title']}. {$data['message']}", 157);
    }

    /** "all departments", or "the Police Department". */
    private function to(string $audience): string
    {
        return $this->announcement->department_id === null ? 'all departments' : "the {$audience}";
    }
}
