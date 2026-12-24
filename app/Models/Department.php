<?php

namespace App\Models;

use App\Models\Concerns\KeyNamedAfterTable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'code', 'phone', 'email'])]
class Department extends Model
{
    use HasFactory, KeyNamedAfterTable;

    protected $primaryKey = 'department_id';

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function responseTeams(): HasMany
    {
        return $this->hasMany(ResponseTeam::class);
    }

    /** Disaster types routed to this department (FR-31). */
    public function disasterTypes(): BelongsToMany
    {
        return $this->belongsToMany(DisasterType::class, 'routing_rules')->withTimestamps();
    }

    /** Incidents routed to this department. */
    public function incidents(): BelongsToMany
    {
        return $this->belongsToMany(Incident::class)->withTimestamps();
    }

    public function announcements(): HasMany
    {
        return $this->hasMany(Announcement::class);
    }

    /** Shelters and hospitals this department runs. */
    public function facilities(): HasMany
    {
        return $this->hasMany(Facility::class);
    }

    /** Evacuation routes this department planned. */
    public function evacuationRoutes(): HasMany
    {
        return $this->hasMany(EvacuationRoute::class);
    }
}
