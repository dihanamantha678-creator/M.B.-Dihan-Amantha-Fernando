<?php

namespace Database\Factories;

use App\Enums\IncidentStatus;
use App\Enums\LocationSource;
use App\Models\DisasterType;
use App\Models\Incident;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Makes test incidents quickly: Incident::factory()->create().
 * By default: a flood in Colombo, waiting for verification.
 *
 * @extends Factory<Incident>
 */
class IncidentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'reported_by' => User::factory(),
            'disaster_type_id' => fn () => DisasterType::firstOrCreate(
                ['slug' => 'flood'],
                ['name' => 'Flood', 'alert_radius_km' => 10],
            )->id,
            'severity' => fake()->numberBetween(1, 5),
            'description' => fake()->sentence(12),
            'district' => 'Colombo',
            'latitude' => 6.9147,
            'longitude' => 79.8520,
            'location_note' => fake()->streetName(),
            'location_source' => LocationSource::Gps,
            'location_accuracy_m' => 20,
            'status' => IncidentStatus::Reported,
        ];
    }

    /** Already verified: Under Investigation. */
    public function verified(): static
    {
        return $this->state(fn () => ['status' => IncidentStatus::UnderInvestigation, 'verified_at' => now()]);
    }

    /** At a given point. */
    public function at(float $latitude, float $longitude, string $district = 'Colombo'): static
    {
        return $this->state(fn () => ['latitude' => $latitude, 'longitude' => $longitude, 'district' => $district]);
    }
}
