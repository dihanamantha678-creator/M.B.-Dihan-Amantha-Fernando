<?php

namespace App\Models;

use App\Enums\IncidentStatus;
use App\Enums\LocationSource;
use App\Enums\MediaType;
use App\Enums\Severity;
use App\Enums\TeamStatus;
use App\Events\IncidentRouted;
use App\Events\IncidentShared;
use App\Events\IncidentStatusChanged;
use App\Events\IncidentVerified;
use App\Events\TeamsChanged;
use App\Exceptions\DispatchRefused;
use App\Models\Concerns\HasCoordinates;
use App\Models\Concerns\KeyNamedAfterTable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

#[Fillable([
    'reported_by', 'disaster_type_id', 'severity', 'description', 'latitude',
    'longitude', 'district', 'location_note', 'location_source', 'location_accuracy_m', 'status', 'verified_by',
    'verified_at', 'rejection_reason', 'duplicate_of_id', 'closed_at',
])]
class Incident extends Model
{
    use HasCoordinates, HasFactory, KeyNamedAfterTable;

    protected $primaryKey = 'incident_id';

    protected function casts(): array
    {
        return [
            'status' => IncidentStatus::class,
            'severity' => Severity::class,
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'location_source' => LocationSource::class,
            'location_accuracy_m' => 'integer',
            'verified_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function disasterType(): BelongsTo
    {
        return $this->belongsTo(DisasterType::class);
    }

    public function media(): HasMany
    {
        return $this->hasMany(IncidentMedia::class);
    }

    /** Departments this incident was routed to (C07), and the ones it was shared with (FR-64). */
    public function departments(): BelongsToMany
    {
        return $this->belongsToMany(Department::class)->withTimestamps();
    }

    /** Who shared it with which extra department, and why (FR-64). Oldest first. */
    public function shares(): HasMany
    {
        return $this->hasMany(IncidentShare::class)->oldest()->oldest('incident_share_id');
    }

    public function dispatches(): HasMany
    {
        return $this->hasMany(Dispatch::class);
    }

    /** Full status history, oldest first (C08). */
    public function statusUpdates(): HasMany
    {
        return $this->hasMany(StatusUpdate::class)->oldest('created_at')->oldest('status_update_id');
    }

    public function alerts(): HasMany
    {
        return $this->hasMany(Alert::class);
    }

    /** The thread (FR-60), oldest first. The id keeps two messages sent in the same second in order. */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class)->oldest()->oldest('message_id');
    }

    public function duplicateOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'duplicate_of_id');
    }

    public function duplicates(): HasMany
    {
        return $this->hasMany(self::class, 'duplicate_of_id');
    }

    /** Where it happened, in words: "Wellawatte, Colombo", or just the district. */
    /**
     * The place as words after the disaster type: "in Kollupitiya, Colombo".
     * No extra "in" when the reporter's note already starts with a place word ("near the fort").
     */
    public function wherePhrase(): string
    {
        $placeWords = 'near|at|in|on|by|opposite|behind|beside|next to|close to|around|outside|inside|along|off';
        $startsWithPlaceWord = preg_match("/^({$placeWords})\\b/i", (string) $this->location_note) === 1;

        return ($startsWithPlaceWord ? '' : 'in ').$this->placeName();
    }

    public function placeName(): string
    {
        return $this->location_note ? $this->location_note.', '.$this->district : $this->district;
    }

    /**
     * Save one photo or video for this report (FR-14, NFR-06).
     * store() gives the file a random 40-letter name, so the sender's file name
     * is never used on disk. The type is read from the file's content, not its name.
     */
    public function addEvidence(UploadedFile $file, User $by): IncidentMedia
    {
        $mime = $file->getMimeType(); // the real type, read from the first bytes of the file

        return $this->media()->create([
            'uploaded_by' => $by->id,
            'path' => $file->store("incidents/{$this->id}", 'local'), // storage/app/private: not public
            'original_name' => Str::limit($file->getClientOriginalName(), 250, ''),
            'mime_type' => $mime,
            'file_type' => MediaType::fromMime($mime),
            'size_kb' => (int) ceil($file->getSize() / 1024),
        ]);
    }

    /**
     * Send this incident to the departments its disaster type's routing rules name (FR-31, FR-32).
     * With no rules, it goes to the fallback department in config/dmeas.php, so it is never lost.
     * Called by the RouteIncidentToDepartments listener after the incident is verified.
     *
     * @return Collection<int, Department>
     */
    public function routeToDepartments(): Collection
    {
        $departments = $this->disasterType->departments;

        if ($departments->isEmpty()) {
            $departments = Department::where('code', config('dmeas.fallback_department'))->get();
        }

        // syncWithoutDetaching: add the links, keep any that already exist, never duplicate.
        $this->departments()->syncWithoutDetaching($departments->modelKeys());

        ActivityLog::record('incident.routed', "Sent incident #{$this->id} to ".$departments->pluck('code')->join(', '), $this);
        IncidentRouted::dispatch($this, $departments->modelKeys());

        return $departments;
    }

    /**
     * Share this incident with one more department (FR-64): help the routing rules (FR-31) did
     * not ask for, such as Local Government for shelter after a fire. The department is added just
     * like a routed one, so the incident appears in its Incidents list, and its officers can send
     * teams and write in the thread. The share row records who asked, and why.
     *
     * Returns null and changes nothing when the department already has the incident, or when the
     * incident is no longer being handled: another officer may have shared or closed it meanwhile.
     */
    public function shareWith(Department $department, User $by, ?string $note = null): ?IncidentShare
    {
        $share = DB::transaction(function () use ($department, $by, $note) {
            // Lock the row first, then check: the same pattern as dispatchTeams().
            $incident = static::whereKey($this->id)->lockForUpdate()->firstOrFail();
            if (! $incident->status->isBeingHandled() || $incident->departments()->whereKey($department->id)->exists()) {
                return null;
            }

            $incident->departments()->attach($department->id);
            $share = $incident->shares()->create([
                'department_id' => $department->id,
                'shared_by' => $by->id,
                'note' => $note,
            ]);

            ActivityLog::record('incident.shared', "Shared incident #{$incident->id} with {$department->code}", $incident);
            IncidentRouted::dispatch($incident, [$department->id]); // its Incidents list and navbar count (FR-34)
            IncidentShared::dispatch($incident, $department); // open report pages

            return $share;
        });

        // The departments and shares this object holds are out of date now.
        $this->unsetRelation('departments')->unsetRelation('shares');

        return $share;
    }

    /**
     * The departments this incident could still be shared with: every department not on it yet.
     *
     * @return Collection<int, Department>
     */
    public function departmentsToShareWith(): Collection
    {
        return Department::whereNotIn('department_id', $this->departments->modelKeys())->orderBy('name')->get();
    }

    /**
     * For each department: how many of its incidents are still waiting for a response team.
     * Sent with live messages, so each department officer's navbar count is exact.
     *
     * @param  array<int, int>  $departmentIds
     * @return array<int, int> department id => count
     */
    public static function waitingCountsFor(array $departmentIds): array
    {
        $counts = [];

        foreach ($departmentIds as $id) {
            $counts[$id] = self::forDepartment($id)->where('status', IncidentStatus::UnderInvestigation)->count();
        }

        return $counts;
    }

    /**
     * Reject this report (FR-17): the reason is saved on the report, so the reporter can see it,
     * and in the history. $duplicateOf links it to the incident it repeats (FR-19).
     */
    public function reject(User $officer, string $reason, ?Incident $duplicateOf = null): void
    {
        $this->moveTo(IncidentStatus::Rejected, $officer, $reason);
        $this->update(['rejection_reason' => $reason, 'duplicate_of_id' => $duplicateOf?->id]);

        ActivityLog::record('incident.rejected', "Rejected incident #{$this->id}", $this);
    }

    /**
     * Incidents this report may repeat (FR-19): the same disaster type, already verified and
     * still active, close by, and reported around the same time. Nearest first, at most 5.
     *
     * @return Collection<int, Incident>
     */
    public function duplicateCandidates(): Collection
    {
        $latitude = (float) $this->latitude;
        $longitude = (float) $this->longitude;
        $hours = config('dmeas.duplicate_window_hours');

        return self::query()
            ->with('disasterType')
            ->whereKeyNot($this->id)
            ->where('disaster_type_id', $this->disaster_type_id)
            ->active()
            ->where('status', '!=', IncidentStatus::Reported)
            ->whereBetween('created_at', [$this->created_at->copy()->subHours($hours), $this->created_at->copy()->addHours($hours)])
            ->withinKm($latitude, $longitude, config('dmeas.duplicate_radius_km'))
            ->withDistanceFrom($latitude, $longitude)
            ->orderBy('distance_km')
            ->limit(5)
            ->get();
    }

    /**
     * Move to the next stage (FR-41, FR-43). Refuses a change the stage rules do not allow,
     * and always writes the history row with who made the change and an optional note.
     */
    public function moveTo(IncidentStatus $next, User $by, ?string $note = null): void
    {
        if (! $this->status->canMoveTo($next)) {
            throw new InvalidArgumentException("An incident cannot move from {$this->status->label()} to {$next->label()}.");
        }

        $from = $this->status;

        $this->statusUpdates()->create([
            'from_status' => $from,
            'to_status' => $next,
            'updated_by' => $by->id,
            'note' => $note,
        ]);

        $this->update(['status' => $next]);

        // A closed incident needs no teams: free every team still there (FR-36). The closing time
        // is kept for the incident history and its exports (FR-57 to FR-59).
        if ($next === IncidentStatus::Closed) {
            $this->update(['closed_at' => now()]);
            $this->dispatches()->ongoing()->get()->each->release();
        }

        // Live update (FR-44): open report pages, and the queue when it left Reported.
        IncidentStatusChanged::dispatch($this, $from);
    }

    /**
     * An officer moves the incident to its next stage (FR-42), with an optional note (FR-43),
     * and it is logged (FR-08). $seen is the stage the officer saw on the page: if the incident
     * has moved on since then, nothing changes and this returns false, so two officers working
     * from the same old page can't both act on it.
     */
    public function changeStage(IncidentStatus $seen, IncidentStatus $next, User $officer, ?string $note = null): bool
    {
        $changed = DB::transaction(function () use ($seen, $next, $officer, $note) {
            // Lock the row first, then check: the same pattern as dispatchTeams().
            $incident = static::whereKey($this->id)->lockForUpdate()->firstOrFail();
            if ($incident->status !== $seen) {
                return false;
            }

            $incident->moveTo($next, $officer, $note); // still checks the allowed order (FR-41)
            ActivityLog::record('incident.status_changed',
                "Moved incident #{$incident->id} from {$seen->label()} to {$next->label()}", $incident);

            return true;
        });

        $this->refresh();

        return $changed;
    }

    /**
     * Send response teams here (FR-35). Each team becomes busy and can't be sent anywhere
     * else until it is released (FR-36). The first team sent moves the incident to
     * Emergency Response Dispatched.
     *
     * All or nothing: if any chosen team is no longer available, nothing is saved and
     * DispatchRefused says which team and why.
     *
     * @param  array<int, int>  $teamIds
     * @return Collection<int, ResponseTeam> the teams that were sent
     *
     * @throws DispatchRefused
     */
    public function dispatchTeams(array $teamIds, User $officer): Collection
    {
        $teams = DB::transaction(function () use ($teamIds, $officer) {
            // Lock this incident's row, then the teams' rows, always in id order so two officers
            // can never wait for each other in a circle. Until the transaction ends, nobody else
            // can change these rows, so the checks below can't go out of date.
            $incident = static::whereKey($this->id)->lockForUpdate()->firstOrFail();
            if (! $incident->status->acceptsTeams()) {
                throw DispatchRefused::incidentNotOpen($incident);
            }

            $teams = ResponseTeam::whereKey($teamIds)->orderBy('response_team_id')->lockForUpdate()->get();
            foreach ($teams as $team) {
                if (! $team->isAvailable()) {
                    throw DispatchRefused::teamBusy($team); // rolls back everything above
                }
            }

            foreach ($teams as $team) {
                $incident->dispatches()->create([
                    'response_team_id' => $team->id,
                    'dispatched_by' => $officer->id,
                    'dispatched_at' => now(),
                ]);
                $team->update(['status' => TeamStatus::Busy]);
            }

            $names = $teams->pluck('name')->join(', ', ' and ');
            if ($incident->status === IncidentStatus::UnderInvestigation) {
                $incident->moveTo(IncidentStatus::ResponseDispatched, $officer, "Sent {$names}.");
            }

            ActivityLog::record('incident.dispatched', "Sent {$names} to incident #{$incident->id}", $incident);
            TeamsChanged::dispatch('sent', $teams, $incident->id);

            return $teams;
        });

        $this->refresh(); // the new status, for whoever holds this object

        return $teams;
    }

    /**
     * Verify this report (FR-17, FR-18): move it to Under Investigation, record who verified it
     * and when, log it (FR-08), and tell the rest of the system with the IncidentVerified event.
     */
    public function verify(User $officer, ?string $note = null): void
    {
        $this->moveTo(IncidentStatus::UnderInvestigation, $officer, $note);
        $this->update(['verified_by' => $officer->id, 'verified_at' => now()]);

        ActivityLog::record('incident.verified', "Verified incident #{$this->id}", $this);
        IncidentVerified::dispatch($this);
    }

    /**
     * True when the pin alone is not enough to find the place:
     * only the district centre, or a device position worse than the limit in config/dmeas.php.
     */
    /**
     * The evacuation route that passes closest to this incident, if it comes inside the alert
     * area: the way out for the people who were alerted (FR-50). Routes are fixed plans, so
     * this links the incident to the nearest one rather than drawing a new route.
     *
     * @param  Collection<int, EvacuationRoute>|null  $routes  already loaded, to save queries
     * @return array{route: EvacuationRoute, km: float}|null
     */
    public function nearestEvacuationRoute(?Collection $routes = null): ?array
    {
        return EvacuationRoute::nearestTo(
            (float) $this->latitude,
            (float) $this->longitude,
            (float) $this->disasterType->alert_radius_km,
            $routes,
        );
    }

    public function hasRoughLocation(): bool
    {
        return $this->location_source === LocationSource::DistrictCentre
            || $this->location_accuracy_m > config('dmeas.rough_location_m');
    }

    /** The accuracy in words, for example "30 m" or "3.2 km". Null when it is not known. */
    public function locationAccuracyText(): ?string
    {
        $metres = $this->location_accuracy_m;

        if ($metres === null) {
            return null;
        }

        return $metres < 1000 ? "{$metres} m" : round($metres / 1000, 1).' km';
    }

    /** Not closed and not rejected. */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereIn('status', IncidentStatus::activeCases());
    }

    /** Verified and not closed: what officers are working on now. */
    public function scopeBeingHandled(Builder $query): Builder
    {
        return $query->whereIn('status', IncidentStatus::beingHandledCases());
    }

    public function scopeAwaitingVerification(Builder $query): Builder
    {
        return $query->where('status', IncidentStatus::Reported);
    }

    public function scopeForDepartment(Builder $query, int $departmentId): Builder
    {
        return $query->whereHas('departments', fn (Builder $q) => $q->whereKey($departmentId));
    }

    public function scopeInDistrict(Builder $query, string $district): Builder
    {
        return $query->where('district', $district);
    }
}
