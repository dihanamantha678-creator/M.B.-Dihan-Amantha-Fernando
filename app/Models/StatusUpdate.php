<?php

namespace App\Models;

use App\Enums\IncidentStatus;
use App\Models\Concerns\KeyNamedAfterTable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Append-only history record (FR-43, NFR-08). */
#[Fillable(['incident_id', 'from_status', 'to_status', 'updated_by', 'note'])]
class StatusUpdate extends Model
{
    use KeyNamedAfterTable;

    protected $primaryKey = 'status_update_id';

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'from_status' => IncidentStatus::class,
            'to_status' => IncidentStatus::class,
            'created_at' => 'datetime',
        ];
    }

    public function incident(): BelongsTo
    {
        return $this->belongsTo(Incident::class);
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
