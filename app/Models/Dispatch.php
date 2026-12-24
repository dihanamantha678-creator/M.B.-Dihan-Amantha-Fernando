<?php

namespace App\Models;

use App\Enums\TeamStatus;
use App\Events\TeamsChanged;
use App\Models\Concerns\KeyNamedAfterTable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

#[Fillable(['incident_id', 'response_team_id', 'dispatched_by', 'dispatched_at', 'completed_at'])]
class Dispatch extends Model
{
    use KeyNamedAfterTable;

    protected $primaryKey = 'dispatch_id';

    protected function casts(): array
    {
        return [
            'dispatched_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function incident(): BelongsTo
    {
        return $this->belongsTo(Incident::class);
    }

    public function responseTeam(): BelongsTo
    {
        return $this->belongsTo(ResponseTeam::class);
    }

    public function dispatcher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dispatched_by');
    }

    public function scopeOngoing(Builder $query): Builder
    {
        return $query->whereNull('completed_at');
    }

    public function isOngoing(): bool
    {
        return $this->completed_at === null;
    }

    /**
     * The team has finished here (FR-36): end this dispatch and make the team available again.
     * Returns false if it was already released, for example by another officer a moment ago.
     */
    public function release(): bool
    {
        $released = DB::transaction(function () {
            // Lock the row, then check: two officers clicking Release at once can't both release it.
            $dispatch = static::whereKey($this->id)->lockForUpdate()->first();
            if (! $dispatch || ! $dispatch->isOngoing()) {
                return false;
            }

            $dispatch->update(['completed_at' => now()]);
            $dispatch->responseTeam->update(['status' => TeamStatus::Available]);

            ActivityLog::record('dispatch.released',
                "Released {$dispatch->responseTeam->name} from incident #{$dispatch->incident_id}", $dispatch->incident);
            TeamsChanged::dispatch('released', collect([$dispatch->responseTeam]), $dispatch->incident_id);

            return true;
        });

        $this->refresh();

        return $released;
    }
}
