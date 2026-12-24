<?php

namespace App\Notifications;

use App\Notifications\Channels\SimulatedSmsChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * Every DMEAS message that must reach a person even when they are not on the site.
 * A notification extends this class and writes its own words; this class decides how it travels:
 *
 *  1. database   saved in the person's inbox first, at once. Nothing is lost while they are
 *                offline: the bell and their dashboard show it when they come back (FR-27, NFR-09).
 *  2. broadcast  shown live, if they have DMEAS open (FR-24).
 *  3. SMS        recorded as a text message, at once (FR-26; DMEAS has no SMS gateway).
 *  4. mail       queued and tried up to 3 times (FR-25, NFR-10). Not for demo @dmeas.test addresses.
 *  5. web push   queued and tried up to 3 times: a notification on their screen even when the
 *                DMEAS tab is closed, on every device where they turned it on (FR-30).
 *
 * Alerts (Part 7), stage updates (Part 7) and messages and announcements (Part 9) all use it,
 * so they all reach people the same way.
 */
abstract class DeliveredEverywhere extends Notification implements ShouldQueue
{
    use Queueable;

    /** Mail and push are tried up to 3 times before they go to the failed_jobs table (NFR-10). */
    public int $tries = 3;

    public function __construct()
    {
        $this->afterCommit(); // never send about something that was then rolled back
    }

    /** The notifications.type value the Alerts page uses: "alert", "update", and later "message". */
    abstract protected function kind(): string;

    /**
     * The short version for the live bar and the push notification:
     * ['title' => ..., 'line' => one sentence, 'url' => where a click goes, 'incident' => id or null].
     */
    abstract protected function summary(object $notifiable): array;

    /** The inbox copy (the notifications.data column). */
    abstract public function toArray(object $notifiable): array;

    abstract public function toMail(object $notifiable): MailMessage;

    /** One text message, at most 160 characters. */
    abstract public function toSms(object $notifiable): string;

    /** Seconds to wait before the 2nd and 3rd try. */
    public function backoff(): array
    {
        return [10, 60];
    }

    public function via(object $notifiable): array
    {
        $channels = ['database', 'broadcast'];

        if (! Str::endsWith(strtolower($notifiable->email), config('dmeas.alerts.no_email_endings'))) {
            $channels[] = 'mail';
        }
        if ($notifiable->phone) {
            $channels[] = SimulatedSmsChannel::class;
        }
        if ($notifiable->pushSubscriptions()->exists()) {
            $channels[] = WebPushChannel::class;
        }

        return $channels;
    }

    /**
     * "sync" runs a channel at once, in this request, so the inbox copy is saved before anything
     * goes out. Mail and push are left out, so they go through the queue (the database queue).
     */
    public function viaConnections(): array
    {
        return ['database' => 'sync', 'broadcast' => 'sync', SimulatedSmsChannel::class => 'sync'];
    }

    /** Each outside service has its own queue, so a slow email never holds up a push notification. */
    public function viaQueues(): array
    {
        return ['mail' => 'mail', WebPushChannel::class => 'push'];
    }

    public function databaseType(object $notifiable): string
    {
        return $this->kind();
    }

    /** The live message: enough for the bell and the bar. */
    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        $summary = $this->summary($notifiable);

        return new BroadcastMessage([
            'kind' => $this->kind(),
            'incident' => $summary['incident'],
            'title' => $summary['title'],
            'line' => $summary['line'],
            'unread' => $notifiable->unreadNotifications()->count(),
        ]);
    }

    /** The notification on the person's screen (public/sw.js shows it and opens 'url' on click). */
    public function toWebPush(object $notifiable, Notification $notification): WebPushMessage
    {
        $summary = $this->summary($notifiable);

        // The same tag replaces an older notification about the same thing, instead of stacking up.
        $tag = "dmeas-{$this->kind()}-".($summary['incident'] ?? $this->id);

        return (new WebPushMessage)
            ->title($summary['title'])
            ->body($summary['line'])
            ->icon('/icons/dmeas-192.png')
            ->tag($tag)
            ->data(['url' => $summary['url']])
            ->options([
                // If the device is off or offline, the push service keeps the message for a day and
                // delivers it when the device is back. A newer message with the same topic replaces it.
                'TTL' => 86400,
                'topic' => substr($tag, 0, 32),
                'urgency' => $this->kind() === 'alert' ? 'high' : 'normal',
            ]);
    }
}
