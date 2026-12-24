<?php

namespace App\Policies;

use App\Enums\IncidentStatus;
use App\Enums\Role;
use App\Models\Incident;
use App\Models\User;

/**
 * Who may do what with an incident (FR-06, NFR-07).
 * Laravel finds this class by its name: IncidentPolicy goes with the Incident model.
 */
class IncidentPolicy
{
    /**
     * The incident history, and its CSV and PDF exports (FR-57 to FR-59): officers. Department
     * officers, government officers and admins already open any report, so they search all of them.
     */
    public function viewAny(User $user): bool
    {
        return $user->isOfficer();
    }

    /** Civilians and officers can report a disaster (FR-10). Responders work on dispatches instead. */
    public function create(User $user): bool
    {
        return $user->role === Role::Civilian || $user->isOfficer();
    }

    /** Verify or reject a report (FR-17): government officers, while it is still waiting. */
    public function review(User $user, Incident $incident): bool
    {
        return $user->role === Role::GovernmentOfficer && $incident->status === IncidentStatus::Reported;
    }

    /**
     * The person who reported it, officers, and responders whose team was sent to it (FR-38).
     * Report evidence is shown only on this page (NFR-07).
     */
    public function view(User $user, Incident $incident): bool
    {
        return $incident->reporter()->is($user)
            || $user->isOfficer()
            || $this->teamWasSent($user, $incident);
    }

    /**
     * Send response teams (FR-35): department officers, on incidents routed to their
     * department, once verified and until closed.
     */
    public function sendTeams(User $user, Incident $incident): bool
    {
        return $user->role === Role::DepartmentOfficer
            && $user->department_id !== null
            && $incident->status->acceptsTeams()
            && $incident->departments->contains('id', $user->department_id);
    }

    /**
     * Move an incident to its next stage (FR-42): government officers on any incident,
     * department officers on incidents routed to their department. Once verified
     * (before that, the verification queue decides) and until closed.
     */
    public function updateStage(User $user, Incident $incident): bool
    {
        if (! $incident->status->isBeingHandled()) {
            return false;
        }

        return $user->role === Role::GovernmentOfficer
            || ($user->role === Role::DepartmentOfficer
                && $user->department_id !== null
                && $incident->departments->contains('id', $user->department_id));
    }

    /**
     * Share the incident with another department (FR-64): the same people who may move its stage.
     * Government officers on any incident, department officers on incidents sent to their own
     * department. Once verified and until closed, while it still needs help.
     */
    public function share(User $user, Incident $incident): bool
    {
        return $this->updateStage($user, $incident);
    }

    /**
     * Read the incident's message thread (FR-60): the people working on it. Government officers
     * and admins, officers of the departments it was sent to, and responders whose team was sent.
     * The thread is internal, so the civilian who reported it never sees it.
     */
    public function readThread(User $user, Incident $incident): bool
    {
        return $user->hasRole(Role::GovernmentOfficer, Role::Admin)
            || $this->departmentIsOn($user, $incident)
            || $this->teamWasSent($user, $incident);
    }

    /** Write in the thread: the same people, until the incident is closed or rejected. */
    public function postMessage(User $user, Incident $incident): bool
    {
        return $incident->status->isActive() && $this->readThread($user, $incident);
    }

    /** A department officer whose department this incident was sent to. */
    private function departmentIsOn(User $user, Incident $incident): bool
    {
        return $user->role === Role::DepartmentOfficer
            && $user->department_id !== null
            && $incident->departments->contains('id', $user->department_id);
    }

    /** A responder whose team has been sent to this incident, now or earlier. */
    private function teamWasSent(User $user, Incident $incident): bool
    {
        return $user->role === Role::Responder
            && $user->response_team_id !== null
            && $incident->dispatches()->where('response_team_id', $user->response_team_id)->exists();
    }
}
