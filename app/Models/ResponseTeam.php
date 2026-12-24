<?php

namespace App\Models;

use App\Enums\TeamStatus;
use App\Events\TeamsChanged;
use App\Models\Concerns\HasCoordinates;
use App\Models\Concerns\KeyNamedAfterTable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['department_id', 'name', 'status', 'latitude', 'longitude', 'location_updated_at'])]
class ResponseTeam extends Model
{
    use HasCoordinates, HasFactory, KeyNamedAfterTable;

    protected $primaryKey = 'response_team_id';

    protected function casts(): array
    {
        return [
            'status' => TeamStatus::class,
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'location_updated_at' => 'datetime',
        ];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /** Responders who belong to this team. */
    public function members(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function dispatches(): HasMany
    {
        return $this->hasMany(Dispatch::class);
    }

    /** The job the team is on now. A team has at most one, because a busy team can't be sent anywhere else (FR-36). */
    public function currentDispatch(): HasOne
    {
        return $this->hasOne(Dispatch::class)->whereNull('completed_at');
    }

    /** Save where the team is now (FR-37). Officers use it to send the nearest team. */
    public function updateLocation(float $latitude, float $longitude): void
    {
        $this->update([
            'latitude' => $latitude,
            'longitude' => $longitude,
            'location_updated_at' => now(),
        ]);

        ActivityLog::record('team.location_updated', "Updated the location of {$this->name}", $this);
        TeamsChanged::dispatch('moved', collect([$this]));
    }

    /**
     * Why this team can't be removed, or null if it can (FR-33). A team that has been sent
     * somewhere is part of incident history, so it stays; responders must be moved first.
     */
    public function removalBlocker(): ?string
    {
        if ($this->dispatches()->exists()) {
            return 'It has been sent to incidents, and that history is kept.';
        }
        if ($this->members()->exists()) {
            return 'Responders belong to it. Move them to another team first, on the Users page.';
        }

        return null;
    }

    public function isAvailable(): bool
    {
        return $this->status === TeamStatus::Available;
    }

    public function scopeAvailable(Builder $query): Builder
    {
        return $query->where('status', TeamStatus::Available);
    }
}
