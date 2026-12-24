<?php

namespace App\Models;

use App\Enums\Role;
use App\Models\Concerns\KeyNamedAfterTable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\DB;

/** department_id null means the announcement goes to all departments (FR-61). */
#[Fillable(['user_id', 'department_id', 'title', 'body'])]
class Announcement extends Model
{
    use KeyNamedAfterTable;

    protected $primaryKey = 'announcement_id';

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /** The people who have opened it (FR-62), with when they did. */
    public function readers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'announcement_reads')->withPivot('read_at');
    }

    /** "All departments" or the department's name. */
    public function audienceLabel(): string
    {
        return $this->department?->name ?? 'All departments';
    }

    /** Announcements a given department should see: its own plus the ones sent to all. */
    public function scopeVisibleTo(Builder $query, ?int $departmentId): Builder
    {
        return $query->where(fn (Builder $q) => $q
            ->whereNull('department_id')
            ->when($departmentId, fn (Builder $q) => $q->orWhere('department_id', $departmentId)));
    }

    /**
     * What a person may see (FR-61). Government officers and admins see every announcement;
     * department officers and responders see the ones to all departments and to their own.
     * Civilians see none: announcements are for the people who respond.
     */
    public function scopeSeenBy(Builder $query, User $user): Builder
    {
        if ($user->hasRole(Role::GovernmentOfficer, Role::Admin)) {
            return $query;
        }

        if (! $user->hasRole(Role::DepartmentOfficer, Role::Responder)) {
            return $query->whereRaw('1 = 0');
        }

        return $query->visibleTo($user->workDepartmentId());
    }

    /** Adds "opened": true once this person has opened it. Until then it is new (FR-62). */
    public function scopeWithOpenedBy(Builder $query, User $user): Builder
    {
        return $query->withExists(['readers as opened' => fn (Builder $q) => $q->whereKey($user->id)]);
    }

    /** Only the ones this person has not opened yet. */
    public function scopeNewFor(Builder $query, User $user): Builder
    {
        return $query->whereDoesntHave('readers', fn (Builder $q) => $q->whereKey($user->id));
    }

    /** Remember that this person has opened it. Opening it again keeps the first time. */
    public function markOpenedBy(User $user): void
    {
        DB::table('announcement_reads')->insertOrIgnore([
            'announcement_id' => $this->id,
            'user_id' => $user->id,
            'read_at' => now(),
        ]);
    }

    /**
     * Who to tell when it is sent: everyone who may see it, apart from the sender. For all
     * departments, that is every department officer, responder, government officer and admin;
     * for one department, its officers and the responders of its teams.
     *
     * @return Collection<int, User>
     */
    public function audience(): Collection
    {
        $staff = [Role::DepartmentOfficer, Role::Responder, Role::GovernmentOfficer, Role::Admin];

        return User::active()
            ->whereKeyNot($this->user_id)
            ->whereIn('role', $staff)
            ->with('responseTeam')
            ->get()
            ->filter(fn (User $user) => $this->department_id === null
                || ($user->hasRole(Role::DepartmentOfficer, Role::Responder) && $user->workDepartmentId() === $this->department_id))
            ->values();
    }
}
