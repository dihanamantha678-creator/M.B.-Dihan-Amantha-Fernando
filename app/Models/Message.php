<?php

namespace App\Models;

use App\Enums\Role;
use App\Models\Concerns\KeyNamedAfterTable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A message in an incident's thread (FR-60). */
#[Fillable(['incident_id', 'user_id', 'body'])]
class Message extends Model
{
    use KeyNamedAfterTable;

    protected $primaryKey = 'message_id';

    public function incident(): BelongsTo
    {
        return $this->belongsTo(Incident::class);
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Who to tell about this message (FR-63): the people working on the incident now, apart
     * from the sender. Officers of its departments, responders of the teams still working there,
     * and anyone else who has written in the thread, such as a government officer who joined in.
     *
     * @return Collection<int, User>
     */
    public function audience(): Collection
    {
        $incident = $this->incident;
        $departmentIds = $incident->departments()->pluck('departments.department_id');
        $teamIds = $incident->dispatches()->ongoing()->pluck('response_team_id');
        $writerIds = $incident->messages()->pluck('user_id');

        return User::active()
            ->whereKeyNot($this->user_id)
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $q) => $q->where('role', Role::DepartmentOfficer)->whereIn('department_id', $departmentIds))
                ->orWhere(fn (Builder $q) => $q->where('role', Role::Responder)->whereIn('response_team_id', $teamIds))
                ->orWhereIn('user_id', $writerIds))
            ->get()
            // Never tell someone who could not open the thread (IncidentPolicy::readThread).
            ->filter(fn (User $user) => $user->can('readThread', $incident))
            ->values();
    }
}
