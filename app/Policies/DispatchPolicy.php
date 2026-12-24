<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Dispatch;
use App\Models\User;

/** Who may release a team from an incident (FR-36). Laravel finds it by name: it goes with Dispatch. */
class DispatchPolicy
{
    /**
     * Officers of the team's own department. Releasing twice is handled by
     * Dispatch::release(), so a second click gets a message, not an error page.
     */
    public function release(User $user, Dispatch $dispatch): bool
    {
        return $user->role === Role::DepartmentOfficer
            && $user->department_id === $dispatch->responseTeam->department_id;
    }
}
