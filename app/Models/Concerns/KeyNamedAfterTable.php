<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * DMEAS names each table's key after the table (users.user_id, alerts.alert_id...), and a
 * foreign key has the same name as the key it points at (sms_logs.alert_id -> alerts.alert_id).
 * Laravel expects every key to be called "id", so this trait tells it the real names:
 *
 * - getForeignKey(): the column other tables use to point here, which is the key's own name
 *   ("alert_id"; Laravel would build "alert_alert_id"). hasMany and belongsToMany use it.
 * - belongsTo(): when no foreign key is given, the column is named like the related key
 *   (Alert::incident() reads alerts.incident_id).
 * - $model->id is kept as a short name for the key, so $alert->id is $alert->alert_id.
 *
 * Each model sets its own $primaryKey.
 */
trait KeyNamedAfterTable
{
    public function getForeignKey()
    {
        return $this->getKeyName();
    }

    public function belongsTo($related, $foreignKey = null, $ownerKey = null, $relation = null)
    {
        // The relationship is named after the method that called this one, as Laravel does.
        $relation ??= debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 2)[1]['function'];
        $foreignKey ??= $this->newRelatedInstance($related)->getKeyName();

        return parent::belongsTo($related, $foreignKey, $ownerKey, $relation);
    }

    /** $model->id: the key, whatever its column is called. */
    public function getIdAttribute(): mixed
    {
        return $this->attributes[$this->getKeyName()] ?? null;
    }
}
