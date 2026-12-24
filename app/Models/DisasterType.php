<?php

namespace App\Models;

use App\Models\Concerns\KeyNamedAfterTable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'slug', 'alert_radius_km', 'safety_instructions'])]
class DisasterType extends Model
{
    use HasFactory, KeyNamedAfterTable;

    protected $primaryKey = 'disaster_type_id';

    protected function casts(): array
    {
        return [
            'alert_radius_km' => 'decimal:2',
        ];
    }

    /** Bootstrap Icons name shown on the report form. */
    public function icon(): string
    {
        return match ($this->slug) {
            'flood' => 'water',
            'landslide' => 'exclamation-diamond',
            'fire' => 'fire',
            'storm' => 'cloud-lightning-rain',
            'industrial-accident' => 'buildings',
            'road-emergency' => 'car-front',
            default => 'exclamation-triangle',
        };
    }

    public function incidents(): HasMany
    {
        return $this->hasMany(Incident::class);
    }

    /** Departments that receive this disaster type (FR-31, FR-32). */
    public function departments(): BelongsToMany
    {
        return $this->belongsToMany(Department::class, 'routing_rules')->withTimestamps();
    }
}
