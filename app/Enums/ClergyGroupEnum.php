<?php

namespace App\Enums;

use App\Traits\WithEnumHelpers;

/**
 * Whether somebody on the clergy page serves now or served before - a past
 * tenure must never read as somebody serving now. What they are (priest,
 * bishop, Pope) is ClergyRankEnum.
 */
enum ClergyGroupEnum: string
{
    use WithEnumHelpers;

    case CURRENT = 'current';
    case PAST = 'past';

    public function isCurrent(): bool
    {
        return $this === self::CURRENT;
    }

    public function isPast(): bool
    {
        return $this === self::PAST;
    }

    public function label(bool $lowercase = false): string
    {
        $label = match ($this) {
            self::CURRENT => 'Serving now',
            self::PAST => 'Served before',
        };

        return $lowercase ? strtolower($label) : $label;
    }
}
