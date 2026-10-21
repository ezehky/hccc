<?php

namespace App\Enums;

use App\Traits\WithEnumHelpers;

/**
 * A seat on a year's harvest committee. Listed publicly in this order.
 */
enum HarvestCommitteeRoleEnum: string
{
    use WithEnumHelpers;

    case CHAIRMAN = 'chairman';

    case VICE_CHAIRMAN = 'vice_chairman';

    case SECRETARY = 'secretary';

    case ASSISTANT_SECRETARY = 'assistant_secretary';

    case FINANCIAL_SECRETARY = 'financial_secretary';

    case TREASURER = 'treasurer';

    case PRO = 'pro';

    case MEMBER = 'member';

    public function label(bool $lowercase = false): string
    {
        $label = match ($this) {
            self::PRO => 'Public Relations Officer',
            self::MEMBER => 'Committee member',
            default => kBreakText($this->name),
        };

        return $lowercase ? strtolower($label) : $label;
    }

    /**
     * Held by one person in a year. Any number of plain members.
     */
    public function isSingleSeat(): bool
    {
        return $this !== self::MEMBER;
    }

    public function rank(): int
    {
        return array_search($this, self::cases(), true);
    }
}
