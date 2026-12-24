<?php

namespace App\Models;

use App\Enums\Role;
use App\Models\Concerns\HasCoordinates;
use App\Models\Concerns\KeyNamedAfterTable;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use NotificationChannels\WebPush\HasPushSubscriptions;

#[Fillable([
    'name', 'email', 'password', 'phone', 'role', 'department_id',
    'response_team_id', 'district', 'latitude', 'longitude', 'is_active',
])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasCoordinates, HasFactory, HasPushSubscriptions, KeyNamedAfterTable, Notifiable;

    protected $primaryKey = 'user_id';

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => Role::class,
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'is_active' => 'boolean',
        ];
    }

    /** The notification centre (FR-26): Laravel's relationship, with DMEAS's Notification model. */
    public function notifications(): MorphMany
    {
        return $this->morphMany(Notification::class, 'notifiable')->latest();
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function responseTeam(): BelongsTo
    {
        return $this->belongsTo(ResponseTeam::class);
    }

    public function reportedIncidents(): HasMany
    {
        return $this->hasMany(Incident::class, 'reported_by');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    public function announcements(): HasMany
    {
        return $this->hasMany(Announcement::class);
    }

    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class);
    }

    public function smsLogs(): HasMany
    {
        return $this->hasMany(SmsLog::class);
    }

    public function hasRole(Role ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }

    /**
     * The department someone works for: a department officer's own, or a responder's team's
     * department. Government officers, admins and civilians have none.
     */
    public function workDepartmentId(): ?int
    {
        return match ($this->role) {
            Role::DepartmentOfficer => $this->department_id,
            Role::Responder => $this->responseTeam?->department_id ?? $this->department_id,
            default => null,
        };
    }

    /** Who someone is at work, shown with their messages: their team, their department or their role. */
    public function workLabel(): string
    {
        return match ($this->role) {
            Role::Responder => $this->responseTeam?->name ?? $this->role->label(),
            Role::DepartmentOfficer => $this->department?->name ?? $this->role->label(),
            default => $this->role->label(),
        };
    }

    public function isAdmin(): bool
    {
        return $this->role === Role::Admin;
    }

    public function isOfficer(): bool
    {
        return $this->role->isOfficer();
    }

    /**
     * Who sees response teams on the map (FR-48): officers and admins see every team, to plan
     * a rescue; responders see their own team. Civilians see none.
     */
    public function seesTeamsOnMap(): bool
    {
        return $this->isOfficer() || $this->role === Role::Responder;
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeCivilians(Builder $query): Builder
    {
        return $query->where('role', Role::Civilian);
    }
}
