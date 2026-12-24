<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Announcement;
use App\Models\User;

/** Who may read and send announcements (FR-61, FR-62). Laravel finds it by its name. */
class AnnouncementPolicy
{
    /** The Announcements page: everyone who responds. Civilians get alerts instead. */
    public function viewAny(User $user): bool
    {
        return $user->role !== Role::Civilian;
    }

    /** One announcement: only if it was sent to all departments or to the reader's own (Announcement::seenBy). */
    public function view(User $user, Announcement $announcement): bool
    {
        return Announcement::seenBy($user)->whereKey($announcement->id)->exists();
    }

    /** Sending: government officers and admins (FR-61). */
    public function create(User $user): bool
    {
        return $user->hasRole(Role::GovernmentOfficer, Role::Admin);
    }
}
