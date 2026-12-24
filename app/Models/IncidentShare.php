<?php

namespace App\Models;

use App\Models\Concerns\KeyNamedAfterTable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One incident shared with one more department (FR-64).
 * Made by Incident::shareWith(), which also adds the department to the incident.
 */
#[Fillable(['incident_id', 'department_id', 'shared_by', 'note'])]
class IncidentShare extends Model
{
    use KeyNamedAfterTable;

    protected $primaryKey = 'incident_share_id';

    public function incident(): BelongsTo
    {
        return $this->belongsTo(Incident::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /** The officer who shared it. */
    public function sharer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'shared_by');
    }
}
