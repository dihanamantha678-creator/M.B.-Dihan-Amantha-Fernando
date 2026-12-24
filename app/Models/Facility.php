<?php

namespace App\Models;

use App\Enums\FacilityType;
use App\Models\Concerns\HasCoordinates;
use App\Models\Concerns\KeyNamedAfterTable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Shelters and hospitals shown on the map (FR-47, FR-49). */
#[Fillable(['type', 'department_id', 'name', 'district', 'address', 'latitude', 'longitude', 'capacity', 'phone'])]
class Facility extends Model
{
    use HasCoordinates, HasFactory, KeyNamedAfterTable;

    protected $primaryKey = 'facility_id';

    protected function casts(): array
    {
        return [
            'type' => FacilityType::class,
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'capacity' => 'integer',
        ];
    }

    /** The department that runs this shelter or hospital. */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /** Evacuation routes whose safe end is this place. */
    public function evacuationRoutes(): HasMany
    {
        return $this->hasMany(EvacuationRoute::class);
    }

    public function scopeShelters(Builder $query): Builder
    {
        return $query->where('type', FacilityType::Shelter);
    }

    public function scopeHospitals(Builder $query): Builder
    {
        return $query->where('type', FacilityType::Hospital);
    }
}
