<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;

/**
 * For models with latitude and longitude columns.
 * Uses MySQL/MariaDB ST_Distance_Sphere, which returns metres.
 */
trait HasCoordinates
{
    /** Only rows within $km of the given point. */
    public function scopeWithinKm(Builder $query, float $latitude, float $longitude, float $km): Builder
    {
        return $query
            ->whereNotNull($this->qualifyColumn('latitude'))
            ->whereNotNull($this->qualifyColumn('longitude'))
            ->whereRaw($this->distanceSql().' <= ?', [$longitude, $latitude, $km * 1000]);
    }

    /**
     * Adds a distance_km column: the straight-line distance from the given point.
     * Use it to sort nearest first: ->withDistanceFrom($lat, $lng)->orderBy('distance_km')
     */
    public function scopeWithDistanceFrom(Builder $query, float $latitude, float $longitude): Builder
    {
        // Keep all the normal columns (e.g. incidents.*) as well as the new one.
        if ($query->getQuery()->columns === null) {
            $query->select($this->qualifyColumn('*'));
        }

        return $query->selectRaw($this->distanceSql().' / 1000 AS distance_km', [$longitude, $latitude]);
    }

    public function hasCoordinates(): bool
    {
        return $this->latitude !== null && $this->longitude !== null;
    }

    /** Distance in metres between this row and POINT(?, ?). MySQL wants longitude first. */
    private function distanceSql(): string
    {
        return 'ST_Distance_Sphere(POINT('.$this->qualifyColumn('longitude').', '.$this->qualifyColumn('latitude').'), POINT(?, ?))';
    }
}
