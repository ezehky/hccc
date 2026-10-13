<?php

namespace App\Enums;

use App\Traits\WithEnumHelpers;

/**
 * A concrete Mass on a concrete date.
 *
 * Moved is not a status: a Mass moved to 07:00 is still SCHEDULED, and the
 * difference between start_time and original_time is what says it moved. That
 * is what keeps the occurrence id - and every intention attached to it - the
 * same through a reschedule.
 */
enum StatusMassOccurrence: int
{
    use WithEnumHelpers;

    case CANCELLED = 0;
    case SCHEDULED = 1;

    /** Marked by staff once the Mass was said. Payment alone never proves it. */
    case COMPLETED = 2;

    public function isCancelled(): bool
    {
        return $this === self::CANCELLED;
    }

    public function isScheduled(): bool
    {
        return $this === self::SCHEDULED;
    }

    public function isCompleted(): bool
    {
        return $this === self::COMPLETED;
    }

    public function color(): string
    {
        return match ($this) {
            self::CANCELLED => 'red',
            self::SCHEDULED => 'green',
            self::COMPLETED => 'zinc',
        };
    }
}
