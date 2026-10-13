<?php

namespace App\Enums;

use App\Traits\WithEnumHelpers;

/**
 * An office appointment. PENDING and CONFIRMED hold the slot; the others let it go.
 */
enum StatusAppointment: int
{
    use WithEnumHelpers;

    case CANCELLED = 0;
    case CONFIRMED = 1;

    /** Requested, waiting for the office to confirm. */
    case PENDING = 2;

    case DECLINED = 3;
    case COMPLETED = 4;

    public function isCancelled(): bool
    {
        return $this === self::CANCELLED;
    }

    public function isConfirmed(): bool
    {
        return $this === self::CONFIRMED;
    }

    public function isPending(): bool
    {
        return $this === self::PENDING;
    }

    public function isDeclined(): bool
    {
        return $this === self::DECLINED;
    }

    public function isCompleted(): bool
    {
        return $this === self::COMPLETED;
    }

    public function label(bool $lowercase = false): string
    {
        $label = match ($this) {
            self::PENDING => 'Request pending',
            default => kBreakText($this->name),
        };

        return $lowercase ? strtolower($label) : $label;
    }

    public function color(): string
    {
        return match ($this) {
            self::CANCELLED, self::DECLINED => 'red',
            self::CONFIRMED => 'green',
            self::PENDING => 'amber',
            self::COMPLETED => 'zinc',
        };
    }

    public function holdsSlot(): bool
    {
        return $this === self::PENDING || $this === self::CONFIRMED;
    }
}
