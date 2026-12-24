<?php

use App\Enums\Role;
use App\Models\Department;
use App\Models\Incident;
use App\Models\ResponseTeam;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

/*
| Private channels for live updates (Part 5).
| Before a browser may listen to a private channel, Echo asks /broadcasting/auth,
| and Laravel runs the matching rule below for the logged-in user. False = 403.
*/

// A user's own channel, for messages to one person (alerts in Part 7).
Broadcast::channel('App.Models.User.{id}', function (User $user, $id) {
    return (string) $user->id === (string) $id;
});

// One report: the same people who may open its page (IncidentPolicy::view, NFR-07).
Broadcast::channel('incidents.{incident}', function (User $user, Incident $incident) {
    return $user->can('view', $incident);
});

// One report's message thread (FR-63): only the people working on it (IncidentPolicy::readThread),
// never the civilian who reported it. "incidents.{incident}" above does not match this name.
Broadcast::channel('incidents.{incident}.thread', function (User $user, Incident $incident) {
    return $user->can('readThread', $incident);
});

// One department: its own department officers (FR-34).
Broadcast::channel('departments.{department}', function (User $user, Department $department) {
    return $user->role === Role::DepartmentOfficer && $user->department_id === $department->id;
});

// One response team: its own responders and its department's officers (ResponseTeamPolicy::view, FR-38).
Broadcast::channel('teams.{team}', function (User $user, ResponseTeam $team) {
    return $user->can('view', $team);
});

// The verification queue: government officers only, like the queue page (FR-16).
Broadcast::channel('verification', function (User $user) {
    return $user->role === Role::GovernmentOfficer;
});

// The map (C09): everyone who is logged in may open it, so everyone may hear "the map changed".
Broadcast::channel('map', function (User $user) {
    return true;
});

// Response teams on the map (FR-48): officers, admins and responders, the people who see team markers.
Broadcast::channel('map.teams', function (User $user) {
    return $user->seesTeamsOnMap();
});
