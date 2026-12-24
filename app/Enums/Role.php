<?php

namespace App\Enums;

enum Role: string
{
    case Civilian = 'civilian';
    case Responder = 'responder';
    case DepartmentOfficer = 'department_officer';
    case GovernmentOfficer = 'government_officer';
    case Admin = 'admin';

    public function label(): string
    {
        return match ($this) {
            self::Civilian => 'Civilian',
            self::Responder => 'Emergency Responder',
            self::DepartmentOfficer => 'Department Officer',
            self::GovernmentOfficer => 'Government Officer',
            self::Admin => 'Administrator',
        };
    }

    /** Officers can submit auto-verified reports and work on incidents. */
    public function isOfficer(): bool
    {
        return in_array($this, [self::DepartmentOfficer, self::GovernmentOfficer, self::Admin], true);
    }
}
