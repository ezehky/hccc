<?php

namespace App\Enums;

use App\Traits\WithEnumHelpers;

/**
 * Whose opening hours a row describes. The parish office and the catechist
 * office are published separately, and a bookable service carries its own -
 * general office hours never imply that a priest is available.
 */
enum OfficeHourGroupEnum: string
{
    use WithEnumHelpers;

    case PARISH_OFFICE = 'parish-office';
    case CATECHIST_OFFICE = 'catechist-office';
    case SERVICE = 'service';

    public function isParishOffice(): bool
    {
        return $this === self::PARISH_OFFICE;
    }

    public function isCatechistOffice(): bool
    {
        return $this === self::CATECHIST_OFFICE;
    }

    public function isService(): bool
    {
        return $this === self::SERVICE;
    }
}
