<?php

namespace App\Enums;

use App\Traits\WithEnumHelpers;

/**
 * Where a "register with the parish" form stands. There is no rejected case:
 * a rejected registration is deleted, so nothing is kept about somebody the
 * parish turned away.
 */
enum StatusRegistration: int
{
    use WithEnumHelpers;

    case PENDING = 0;
    case APPROVED = 1;

    public function isPending(): bool
    {
        return $this === self::PENDING;
    }

    public function isApproved(): bool
    {
        return $this === self::APPROVED;
    }

    public function label(bool $lowercase = false): string
    {
        $label = match ($this) {
            self::PENDING => 'Approval pending',
            self::APPROVED => 'Approved',
        };

        return $lowercase ? strtolower($label) : $label;
    }

    public function color(): string
    {
        return match ($this) {
            self::PENDING => 'amber',
            self::APPROVED => 'green',
        };
    }
}
