<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\ResponseTeam;
use App\Models\User;

/** Who may work with a response team (FR-37, FR-38). Laravel finds it by name: it goes with ResponseTeam. */
class ResponseTeamPolicy
{
    /**
     * The team's own responders, and the officers of its department.
     * Also decides who may listen to the team's live channel (routes/channels.php).
     */
    public function view(User $user, ResponseTeam $team): bool
    {
        return ($user->role === Role::Responder && $user->response_team_id === $team->id)
            || ($user->role === Role::DepartmentOfficer && $user->department_id === $team->department_id);
    }

    /** Save where the team is now (FR-37): the same people. */
    public function updateLocation(User $user, ResponseTeam $team): bool
    {
        return $this->view($user, $team);
    }
}
