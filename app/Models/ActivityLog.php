<?php

namespace App\Models;

use App\Models\Concerns\KeyNamedAfterTable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** Append-only audit record (FR-08, NFR-08). */
#[Fillable(['user_id', 'action', 'description', 'subject_type', 'subject_id', 'ip_address'])]
class ActivityLog extends Model
{
    use KeyNamedAfterTable;

    protected $primaryKey = 'activity_log_id';

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Record an action by the logged-in user.
     * Example: ActivityLog::record('incident.verified', 'Verified incident #12', $incident);
     */
    public static function record(string $action, ?string $description = null, ?Model $subject = null): self
    {
        return self::create([
            'user_id' => auth()->id(),
            'action' => $action,
            'description' => $description,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'ip_address' => request()->ip(),
        ]);
    }
}
