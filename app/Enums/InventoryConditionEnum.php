<?php

namespace App\Enums;

use App\Traits\WithEnumHelpers;

/**
 * The state an inventory item is in. An item given away or lost is marked so
 * rather than deleted, so the list still accounts for it.
 */
enum InventoryConditionEnum: string
{
    use WithEnumHelpers;

    case NEW = 'new';

    case GOOD = 'good';

    case FAIR = 'fair';

    case NEEDS_REPAIR = 'needs_repair';

    case DAMAGED = 'damaged';

    case LOST = 'lost';

    case DISPOSED = 'disposed';

    public function label(bool $lowercase = false): string
    {
        $label = match ($this) {
            self::NEEDS_REPAIR => 'Needs repair',
            self::DISPOSED => 'Given away or sold',
            default => kBreakText($this->name),
        };

        return $lowercase ? strtolower($label) : $label;
    }

    public function color(): string
    {
        return match ($this) {
            self::NEW, self::GOOD => 'green',
            self::FAIR => 'lime',
            self::NEEDS_REPAIR => 'amber',
            self::DAMAGED => 'orange',
            self::LOST => 'red',
            self::DISPOSED => 'zinc',
        };
    }

    /**
     * Still held: counted in the list's total value.
     */
    public function isHeld(): bool
    {
        return ! \in_array($this, [self::LOST, self::DISPOSED], true);
    }
}
