<?php

namespace App\Enums;

use App\Traits\WithEnumHelpers;

/**
 * How a parish programme recurs: every day, on chosen weekdays, or on one
 * weekday of each month - "the last Saturday", "the third Friday".
 */
enum ProgrammeRepeatEnum: string
{
    use WithEnumHelpers;

    case DAILY = 'daily';
    case WEEKLY = 'weekly';
    case MONTHLY = 'monthly';

    public function label(bool $lowercase = false): string
    {
        $label = match ($this) {
            self::DAILY => 'Every day',
            self::WEEKLY => 'On chosen weekdays',
            self::MONTHLY => 'Once a month',
        };

        return $lowercase ? strtolower($label) : $label;
    }

    public function isDaily(): bool
    {
        return $this === self::DAILY;
    }

    public function isWeekly(): bool
    {
        return $this === self::WEEKLY;
    }

    public function isMonthly(): bool
    {
        return $this === self::MONTHLY;
    }

    /**
     * The week of the month a monthly programme falls in. -1 is the last.
     *
     * @return array<int, string>
     */
    public static function monthWeeks(): array
    {
        return [1 => 'First', 2 => 'Second', 3 => 'Third', 4 => 'Fourth', -1 => 'Last'];
    }
}
