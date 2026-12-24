<?php

namespace App\Models;

use App\Models\Concerns\KeyNamedAfterTable;
use Illuminate\Notifications\DatabaseNotification;

/**
 * A notification in a person's notification centre (FR-26, FR-28), with the key named
 * notification_id like every other DMEAS table.
 *
 * Laravel's database channel saves a new notification with an "id" field; setIdAttribute
 * puts that value into notification_id.
 */
class Notification extends DatabaseNotification
{
    use KeyNamedAfterTable;

    protected $primaryKey = 'notification_id';

    public function setIdAttribute(string $value): void
    {
        $this->attributes['notification_id'] = $value;
    }
}
