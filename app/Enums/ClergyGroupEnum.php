<?php

namespace App\Enums;

use App\Traits\WithEnumHelpers;

/**
 * Keeps current clergy, past priests and local ordinaries apart - a past
 * tenure must never read as somebody serving now.
 */
enum ClergyGroupEnum: string
{
    use WithEnumHelpers;

    case CURRENT = 'current';
    case PAST = 'past';

    /** Bishops and archbishops of the local Church. */
    case ORDINARY = 'ordinary';

    public function isCurrent(): bool
    {
        return $this === self::CURRENT;
    }

    public function isPast(): bool
    {
        return $this === self::PAST;
    }

    public function isOrdinary(): bool
    {
        return $this === self::ORDINARY;
    }

    public function label(bool $lowercase = false): string
    {
        $label = match ($this) {
            self::CURRENT => 'Current clergy',
            self::PAST => 'Past priests',
            self::ORDINARY => 'Local ordinaries',
        };

        return $lowercase ? strtolower($label) : $label;
    }
}
