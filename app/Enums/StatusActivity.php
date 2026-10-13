<?php

namespace App\Enums;

use App\Traits\WithEnumHelpers;

/**
 * A dated activity: a harvest Sunday, a parish event.
 */
enum StatusActivity: int
{
    use WithEnumHelpers;

    case CANCELLED = 0;
    case SCHEDULED = 1;
    case POSTPONED = 2;

    /** It happened. Galleries and videos usually follow. */
    case HELD = 3;

    public function isCancelled(): bool
    {
        return $this === self::CANCELLED;
    }

    public function isScheduled(): bool
    {
        return $this === self::SCHEDULED;
    }

    public function isPostponed(): bool
    {
        return $this === self::POSTPONED;
    }

    public function isHeld(): bool
    {
        return $this === self::HELD;
    }

    public function color(): string
    {
        return match ($this) {
            self::CANCELLED => 'red',
            self::SCHEDULED => 'green',
            self::POSTPONED => 'amber',
            self::HELD => 'zinc',
        };
    }
}
