<?php

namespace App\Enums;

use App\Traits\WithEnumHelpers;

/**
 * The office a society account holds. Each one is scoped to a single society.
 */
enum SocietyOfficerEnum: string
{
    use WithEnumHelpers;

    case PRESIDENT = 'president';
    case SECRETARY = 'secretary';

    public function isPresident(): bool
    {
        return $this === self::PRESIDENT;
    }

    public function isSecretary(): bool
    {
        return $this === self::SECRETARY;
    }
}
