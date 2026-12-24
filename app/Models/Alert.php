<?php

namespace App\Models;

use App\Models\Concerns\KeyNamedAfterTable;
use App\Notifications\NearbyIncidentAlert;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Notification;

#[Fillable(['incident_id', 'sent_by', 'radius_km', 'message', 'safety_instructions', 'recipients_count'])]
class Alert extends Model
{
    use KeyNamedAfterTable;

    protected $primaryKey = 'alert_id';

    protected function casts(): array
    {
        return [
            'radius_km' => 'decimal:2',
            'recipients_count' => 'integer',
        ];
    }

    /**
     * Alert everyone whose home is inside the disaster type's alert radius (FR-20, FR-21).
     * The alert is saved first, with a copy of its words (FR-23), then each person is notified.
     * Called once, when the incident is verified; a second call does nothing.
     */
    public static function issueFor(Incident $incident, ?User $by = null): ?self
    {
        if ($incident->alerts()->exists()) {
            return null;
        }

        $incident->loadMissing('disasterType');
        $type = $incident->disasterType;
        $radiusKm = (float) $type->alert_radius_km;

        // Active users with a home location within the radius (ST_Distance_Sphere, from HasCoordinates).
        $people = User::active()->withinKm((float) $incident->latitude, (float) $incident->longitude, $radiusKm)->get();

        $alert = $incident->alerts()->create([
            'sent_by' => $by?->id,
            'radius_km' => $radiusKm,
            'message' => "{$type->name} {$incident->wherePhrase()}. Severity {$incident->severity->value}: {$incident->severity->label()}.",
            'safety_instructions' => $type->safety_instructions ?: 'Avoid the area and follow instructions from officers.',
            'recipients_count' => $people->count(),
        ]);

        Notification::send($people, new NearbyIncidentAlert($alert));
        ActivityLog::record('alert.sent',
            "Alerted {$people->count()} people within {$radiusKm} km of incident #{$incident->id}", $incident);

        return $alert;
    }

    public function incident(): BelongsTo
    {
        return $this->belongsTo(Incident::class);
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    public function smsLogs(): HasMany
    {
        return $this->hasMany(SmsLog::class);
    }
}
