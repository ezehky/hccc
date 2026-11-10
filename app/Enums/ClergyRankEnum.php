<?php

namespace App\Enums;

use App\Traits\WithEnumHelpers;

/**
 * What a member of the clergy page is, from the Pope down - the filter on the
 * public Clergy page. Whether they serve now or served before is a separate
 * question, ClergyGroupEnum, so a past parish priest and a former archbishop
 * are each filed under their own rank.
 *
 * "Other" is for whoever the parish lists who is none of these: a deacon, a
 * religious brother or sister, a seminarian on placement.
 */
enum ClergyRankEnum: string
{
    use WithEnumHelpers;

    case POPE = 'pope';
    case ARCHBISHOP = 'archbishop';
    case BISHOP = 'bishop';
    case PRIEST = 'priest';
    case OTHER = 'other';

    public function isPriest(): bool
    {
        return $this === self::PRIEST;
    }

    /**
     * The singular, for a select and a profile: "Archbishop".
     */
    public function label(bool $lowercase = false): string
    {
        $label = match ($this) {
            self::POPE => 'Pope',
            self::ARCHBISHOP => 'Archbishop',
            self::BISHOP => 'Bishop',
            self::PRIEST => 'Priest',
            self::OTHER => 'Other',
        };

        return $lowercase ? strtolower($label) : $label;
    }

    /**
     * The filter chip and the list heading: "Archbishops".
     */
    public function pluralLabel(): string
    {
        return match ($this) {
            self::POPE => 'Pope',
            self::ARCHBISHOP => 'Archbishops',
            self::BISHOP => 'Bishops',
            self::PRIEST => 'Priests',
            self::OTHER => 'Other',
        };
    }

    /**
     * The heading over those no longer serving: "Past archbishops".
     */
    public function pastLabel(): string
    {
        return match ($this) {
            self::POPE => 'Past popes',
            self::OTHER => 'Served before',
            default => 'Past '.strtolower($this->pluralLabel()),
        };
    }
}
