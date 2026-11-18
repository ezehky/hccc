<?php

namespace App\Enums;

use App\Traits\WithEnumHelpers;

/**
 * How the parish groups its societies on the public directory.
 *
 * ZONE is not a kind of society somebody picks. It marks the society row that
 * carries a zone's executive, roll, notices and accounts - see
 * societies.zone_id - and only ZoneService writes it. OUTSTATION is the same
 * for an outstation's own community, written only by OutstationService.
 * selectable() is the list for a picker.
 */
enum SocietyGroupEnum: string
{
    use WithEnumHelpers;

    case SOCIETY = 'society';
    case CONFRATERNITY = 'confraternity';
    case APOSTOLATE = 'apostolate';
    case MINISTRY = 'ministry';
    case YOUTH = 'youth';
    case ZONE = 'zone';
    case OUTSTATION = 'outstation';

    /**
     * The groups an administrator can file a society under.
     *
     * @return array<int, self>
     */
    public static function selectable(): array
    {
        return array_values(array_filter(self::cases(), fn (self $case) => $case !== self::ZONE && $case !== self::OUTSTATION));
    }

    public function isZone(): bool
    {
        return $this === self::ZONE;
    }

    public function isOutstation(): bool
    {
        return $this === self::OUTSTATION;
    }

    public function isSociety(): bool
    {
        return $this === self::SOCIETY;
    }

    public function isConfraternity(): bool
    {
        return $this === self::CONFRATERNITY;
    }

    public function isApostolate(): bool
    {
        return $this === self::APOSTOLATE;
    }

    public function isMinistry(): bool
    {
        return $this === self::MINISTRY;
    }

    public function isYouth(): bool
    {
        return $this === self::YOUTH;
    }

    public function color(): string
    {
        return match ($this) {
            self::SOCIETY => 'blue',
            self::CONFRATERNITY => 'purple',
            self::APOSTOLATE => 'green',
            self::MINISTRY => 'amber',
            self::YOUTH => 'sky',
            self::ZONE => 'lime',
            self::OUTSTATION => 'teal',
        };
    }
}
