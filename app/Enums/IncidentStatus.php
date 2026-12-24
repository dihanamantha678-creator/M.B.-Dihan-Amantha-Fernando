<?php

namespace App\Enums;

enum IncidentStatus: string
{
    case Reported = 'reported';
    case UnderInvestigation = 'under_investigation';
    case ResponseDispatched = 'response_dispatched';
    case AreaEvacuated = 'area_evacuated';
    case UnderControl = 'under_control';
    case Closed = 'closed';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Reported => 'Reported',
            self::UnderInvestigation => 'Under Investigation',
            self::ResponseDispatched => 'Emergency Response Dispatched',
            self::AreaEvacuated => 'Area Evacuated',
            self::UnderControl => 'Situation Under Control',
            self::Closed => 'Disaster Resolved / Closed',
            self::Rejected => 'Rejected',
        };
    }

    /**
     * Allowed next stages (FR-41). Area Evacuated can be skipped,
     * and a report can only be rejected before it is verified.
     *
     * @return array<int, self>
     */
    public function allowedNext(): array
    {
        return match ($this) {
            self::Reported => [self::UnderInvestigation, self::Rejected],
            self::UnderInvestigation => [self::ResponseDispatched, self::Closed],
            self::ResponseDispatched => [self::AreaEvacuated, self::UnderControl],
            self::AreaEvacuated => [self::UnderControl],
            self::UnderControl => [self::Closed],
            self::Closed, self::Rejected => [],
        };
    }

    /**
     * The main path a report moves along, shown to civilians as a progress track.
     * Rejected is not on it.
     *
     * @return array<int, self>
     */
    public static function track(): array
    {
        return [
            self::Reported,
            self::UnderInvestigation,
            self::ResponseDispatched,
            self::AreaEvacuated,
            self::UnderControl,
            self::Closed,
        ];
    }

    /** Position on the track, 1 to 6, or null for Rejected. */
    public function step(): ?int
    {
        $index = array_search($this, self::track(), true);

        return $index === false ? null : $index + 1;
    }

    /** Bootstrap colour used for this stage's badge. */
    public function badgeClass(): string
    {
        return match ($this) {
            self::Reported => 'text-bg-secondary',
            self::UnderInvestigation => 'text-bg-info',
            self::ResponseDispatched => 'text-bg-primary',
            self::AreaEvacuated => 'text-bg-warning',
            self::UnderControl => 'text-bg-success',
            self::Closed => 'text-bg-dark',
            self::Rejected => 'text-bg-danger',
        };
    }

    public function canMoveTo(self $next): bool
    {
        return in_array($next, $this->allowedNext(), true);
    }

    /**
     * Verified and not closed yet: the stages in which officers work on an incident.
     * Not while Reported: nobody has checked that the report is real.
     */
    public function isBeingHandled(): bool
    {
        return in_array($this, [self::UnderInvestigation, self::ResponseDispatched, self::AreaEvacuated, self::UnderControl], true);
    }

    /** @return array<int, self> */
    public static function beingHandledCases(): array
    {
        return array_values(array_filter(self::cases(), fn (self $s) => $s->isBeingHandled()));
    }

    /** Teams can be sent (FR-35) while the incident is being handled. */
    public function acceptsTeams(): bool
    {
        return $this->isBeingHandled();
    }

    /**
     * The stages an officer can choose on the "Update the stage" form (FR-42): the allowed next
     * stages, except Emergency Response Dispatched, which only sending a team sets (FR-35),
     * and Rejected, which only the verification queue sets (FR-17).
     *
     * @return array<int, self>
     */
    public function officerChoices(): array
    {
        return array_values(array_filter(
            $this->allowedNext(),
            fn (self $next) => ! in_array($next, [self::ResponseDispatched, self::Rejected], true),
        ));
    }

    /** One line saying what the stage means, shown beside each choice. */
    public function meaning(): string
    {
        return match ($this) {
            self::Reported => 'Sent by a member of the public, not checked yet.',
            self::UnderInvestigation => 'Checked and verified. Departments are deciding what to send.',
            self::ResponseDispatched => 'Response teams are on their way or working.',
            self::AreaEvacuated => 'People have been moved away from the danger area.',
            self::UnderControl => 'The danger is contained. Teams may still be working.',
            self::Closed => 'The situation is resolved. Any teams still there are released.',
            self::Rejected => 'Not accepted after checking.',
        };
    }

    /** Still needs attention: not closed and not rejected. */
    public function isActive(): bool
    {
        return ! in_array($this, [self::Closed, self::Rejected], true);
    }

    /** @return array<int, self> */
    public static function activeCases(): array
    {
        return array_values(array_filter(self::cases(), fn (self $s) => $s->isActive()));
    }
}
