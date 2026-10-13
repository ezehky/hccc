<?php

namespace App\Enums;

use App\Traits\WithEnumHelpers;

/**
 * How the parish groups its societies on the public directory.
 */
enum SocietyGroupEnum: string
{
    use WithEnumHelpers;

    case SOCIETY = 'society';
    case CONFRATERNITY = 'confraternity';
    case APOSTOLATE = 'apostolate';
    case MINISTRY = 'ministry';
    case YOUTH = 'youth';

    public function isSociety(): bool
    {
        return $this === self::SOCIETY;
    }

    public function isConfraternity(): bool
    {
        return $this === self::CONFRATERNITY;
    }

    public function isApostolate(): bool
    {
        return $this === self::APOSTOLATE;
    }

    public function isMinistry(): bool
    {
        return $this === self::MINISTRY;
    }

    public function isYouth(): bool
    {
        return $this === self::YOUTH;
    }

    public function color(): string
    {
        return match ($this) {
            self::SOCIETY => 'blue',
            self::CONFRATERNITY => 'purple',
            self::APOSTOLATE => 'green',
            self::MINISTRY => 'amber',
            self::YOUTH => 'sky',
        };
    }
}
