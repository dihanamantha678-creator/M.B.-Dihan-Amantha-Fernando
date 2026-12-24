<?php

namespace App\Models;

use App\Models\Concerns\KeyNamedAfterTable;
use App\Support\Distance;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A fixed route stored as a list of [latitude, longitude] points (FR-50). The first point is
 * on the danger side and the last point is the safe end.
 */
#[Fillable(['department_id', 'facility_id', 'name', 'district', 'description', 'path'])]
class EvacuationRoute extends Model
{
    use KeyNamedAfterTable;

    protected $primaryKey = 'evacuation_route_id';

    protected function casts(): array
    {
        return [
            'path' => 'array',
        ];
    }

    /** The department that planned this route. */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /** The shelter or hospital at the safe end, if the route ends at one. */
    public function destination(): BelongsTo
    {
        return $this->belongsTo(Facility::class, 'facility_id');
    }

    /** How far a point is from the nearest part of this route, in km. */
    public function distanceKmFrom(float $lat, float $lng): float
    {
        return Distance::toPathKm($lat, $lng, $this->path ?? []);
    }

    /** How long the route is from start to safe end, in km. */
    public function lengthKm(): float
    {
        return Distance::pathKm($this->path ?? []);
    }

    /**
     * The route that passes closest to a point, if any of them comes within $withinKm.
     * Pass routes already loaded to save one query per incident on the map.
     *
     * @param  Collection<int, EvacuationRoute>|null  $routes
     * @return array{route: EvacuationRoute, km: float}|null
     */
    public static function nearestTo(float $lat, float $lng, float $withinKm, ?Collection $routes = null): ?array
    {
        $nearest = ($routes ?? self::all())
            ->map(fn (EvacuationRoute $route) => ['route' => $route, 'km' => $route->distanceKmFrom($lat, $lng)])
            ->sortBy('km')
            ->first();

        return $nearest !== null && $nearest['km'] <= $withinKm ? $nearest : null;
    }
}
