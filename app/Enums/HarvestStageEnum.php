<?php

namespace App\Enums;

use App\Traits\WithEnumHelpers;

/**
 * Where an annual harvest programme has got to. Set by staff, never inferred
 * from the calendar - a harvest can run late or start early.
 */
enum HarvestStageEnum: string
{
    use WithEnumHelpers;

    case PLANNING = 'planning';

    /** Committee appointed, programme being prepared. */
    case COMMITTEE = 'committee';

    /** The Sunday-by-Sunday activities are under way. */
    case PROGRAMME = 'programme';

    case FINAL_DAY = 'final-day';

    /** Archived. Payments are refused unless an admin reopens settlement. */
    case CLOSED = 'closed';

    public function isPlanning(): bool
    {
        return $this === self::PLANNING;
    }

    public function isCommittee(): bool
    {
        return $this === self::COMMITTEE;
    }

    public function isProgramme(): bool
    {
        return $this === self::PROGRAMME;
    }

    public function isFinalDay(): bool
    {
        return $this === self::FINAL_DAY;
    }

    public function isClosed(): bool
    {
        return $this === self::CLOSED;
    }

    public function label(bool $lowercase = false): string
    {
        $label = match ($this) {
            self::COMMITTEE => 'Committee stage',
            self::PROGRAMME => 'Programme running',
            default => kBreakText($this->name),
        };

        return $lowercase ? strtolower($label) : $label;
    }

    public function color(): string
    {
        return match ($this) {
            self::PLANNING, self::CLOSED => 'zinc',
            self::COMMITTEE => 'blue',
            self::PROGRAMME => 'green',
            self::FINAL_DAY => 'amber',
        };
    }

    public function acceptsPayments(): bool
    {
        return $this !== self::CLOSED;
    }
}
