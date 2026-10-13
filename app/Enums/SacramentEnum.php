<?php

namespace App\Enums;

use App\Traits\WithEnumHelpers;

/**
 * The seven sacraments. Holy Orders is information and referral only - there is
 * no local booking flow for it.
 */
enum SacramentEnum: string
{
    use WithEnumHelpers;

    case BAPTISM = 'baptism';
    case FIRST_HOLY_COMMUNION = 'first-holy-communion';
    case CONFIRMATION = 'confirmation';
    case MATRIMONY = 'matrimony';
    case RECONCILIATION = 'reconciliation';

    /** Anointing of the Sick. */
    case ANOINTING = 'anointing';

    case HOLY_ORDERS = 'holy-orders';

    public function isBaptism(): bool
    {
        return $this === self::BAPTISM;
    }

    public function isFirstHolyCommunion(): bool
    {
        return $this === self::FIRST_HOLY_COMMUNION;
    }

    public function isConfirmation(): bool
    {
        return $this === self::CONFIRMATION;
    }

    public function isMatrimony(): bool
    {
        return $this === self::MATRIMONY;
    }

    public function isReconciliation(): bool
    {
        return $this === self::RECONCILIATION;
    }

    public function isAnointing(): bool
    {
        return $this === self::ANOINTING;
    }

    public function isHolyOrders(): bool
    {
        return $this === self::HOLY_ORDERS;
    }

    public function label(bool $lowercase = false): string
    {
        $label = match ($this) {
            self::ANOINTING => 'Anointing of the Sick',
            default => kBreakText($this->name),
        };

        return $lowercase ? strtolower($label) : $label;
    }
}
