<?php

namespace App\Models;

use App\Models\Concerns\KeyNamedAfterTable;
use NotificationChannels\WebPush\PushSubscription as WebPushSubscription;

/**
 * A browser that agreed to receive push notifications (FR-30), from the webpush package,
 * with the key named push_subscription_id like every other DMEAS table.
 * config/webpush.php points the package at this model.
 */
class PushSubscription extends WebPushSubscription
{
    use KeyNamedAfterTable;

    protected $primaryKey = 'push_subscription_id';
}
