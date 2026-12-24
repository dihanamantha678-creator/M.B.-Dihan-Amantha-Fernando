<?php

namespace App\Enums;

enum TeamStatus: string
{
    case Available = 'available';
    case Busy = 'busy';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    /** Bootstrap colour for this status's badge. */
    public function badgeClass(): string
    {
        return match ($this) {
            self::Available => 'text-bg-success',
            self::Busy => 'text-bg-warning',
        };
    }
}
