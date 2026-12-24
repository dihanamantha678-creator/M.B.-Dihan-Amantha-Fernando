<?php

namespace App\Enums;

enum FacilityType: string
{
    case Shelter = 'shelter';
    case Hospital = 'hospital';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
