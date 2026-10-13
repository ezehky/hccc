<?php

namespace App\Enums;

use App\Traits\WithEnumHelpers;

/**
 * How an intention type is priced. Read from the server-side rule at checkout
 * and frozen onto the booking, so editing a rule never re-prices a booking
 * somebody has already submitted.
 */
enum MassPricingEnum: string
{
    use WithEnumHelpers;

    /** The amount times the number of Masses selected. */
    case PER_MASS = 'per-mass';

    /** One amount for the whole booking, however many Masses. */
    case FIXED = 'fixed';

    /** The offerer chooses the amount, at or above any minimum. */
    case VOLUNTARY = 'voluntary';

    /** No offering is taken. */
    case FREE = 'free';

    public function isPerMass(): bool
    {
        return $this === self::PER_MASS;
    }

    public function isFixed(): bool
    {
        return $this === self::FIXED;
    }

    public function isVoluntary(): bool
    {
        return $this === self::VOLUNTARY;
    }

    public function isFree(): bool
    {
        return $this === self::FREE;
    }

    public function label(bool $lowercase = false): string
    {
        $label = match ($this) {
            self::PER_MASS => 'Per Mass',
            self::FIXED => 'Fixed for the booking',
            self::VOLUNTARY => 'Voluntary offering',
            self::FREE => 'No offering',
        };

        return $lowercase ? strtolower($label) : $label;
    }

    public function color(): string
    {
        return match ($this) {
            self::PER_MASS => 'blue',
            self::FIXED => 'purple',
            self::VOLUNTARY => 'sky',
            self::FREE => 'zinc',
        };
    }

    public function takesPayment(): bool
    {
        return $this !== self::FREE;
    }
}
