<?php

namespace App\Enums;

use App\Traits\WithEnumHelpers;

/**
 * The rank of a liturgical day, as the parish enters it. Decides the badge on
 * the saint and calendar pages and whether a day earns a label on the month
 * grid - an ordinary weekday does not.
 */
enum LiturgicalRankEnum: string
{
    use WithEnumHelpers;

    case SOLEMNITY = 'solemnity';

    case FEAST = 'feast';

    case MEMORIAL = 'memorial';

    case OPTIONAL_MEMORIAL = 'optional-memorial';

    case SUNDAY = 'sunday';

    case WEEKDAY = 'weekday';

    public function isWeekday(): bool
    {
        return $this === self::WEEKDAY;
    }

    public function label(bool $lowercase = false): string
    {
        $label = match ($this) {
            self::SOLEMNITY => 'Solemnity',
            self::FEAST => 'Feast',
            self::MEMORIAL => 'Memorial',
            self::OPTIONAL_MEMORIAL => 'Optional Memorial',
            self::SUNDAY => 'Sunday',
            self::WEEKDAY => 'Weekday',
        };

        return $lowercase ? strtolower($label) : $label;
    }

    public function color(): string
    {
        return match ($this) {
            self::SOLEMNITY => 'amber',
            self::FEAST => 'red',
            self::MEMORIAL => 'blue',
            self::OPTIONAL_MEMORIAL => 'yellow',
            self::SUNDAY => 'green',
            self::WEEKDAY => 'zinc',
        };
    }
}
