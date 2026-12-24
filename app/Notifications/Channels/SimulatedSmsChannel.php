<?php

namespace App\Notifications\Channels;

use App\Models\SmsLog;
use Illuminate\Notifications\Notification;

/**
 * Simulated SMS (FR-26). DMEAS has no SMS gateway, so instead of sending a text message
 * this saves it in the sms_logs table, where the person and the admins can see it.
 * A notification uses it by listing SimulatedSmsChannel::class in via() and having toSms().
 */
class SimulatedSmsChannel
{
    public function send(object $notifiable, Notification $notification): void
    {
        if (! $notifiable->phone) {
            return;
        }

        SmsLog::create([
            'user_id' => $notifiable->id,
            'alert_id' => $notification->alert->id ?? null,
            'phone' => $notifiable->phone,
            'message' => $notification->toSms($notifiable),
        ]);
    }
}
