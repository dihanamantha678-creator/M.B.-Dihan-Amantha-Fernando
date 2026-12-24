<?php

namespace App\Listeners;

use Illuminate\Auth\Events\Logout;

/**
 * Logging out turns off browser push on that device (FR-30), so on a shared computer the
 * next person doesn't see the previous person's alerts. Their other devices stay on.
 */
class TurnOffPushOnLogout
{
    public function handle(Logout $event): void
    {
        $endpoint = session()->pull('push_endpoint');

        if ($endpoint && $event->user && method_exists($event->user, 'deletePushSubscription')) {
            $event->user->deletePushSubscription($endpoint);
        }
    }
}
