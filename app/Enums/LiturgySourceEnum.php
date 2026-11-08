<?php

namespace App\Enums;

use App\Traits\WithEnumHelpers;

/**
 * Where a liturgical day's readings and reflection came from.
 *
 * What the parish enters is never overwritten by a fetch; a fetched day is
 * marked so the readings page can credit the feed, and so an editor saving
 * it by hand turns it into the parish's own.
 */
enum LiturgySourceEnum: string
{
    use WithEnumHelpers;

    case MANUAL = 'manual';

    case EVANGELIZO = 'evangelizo';

    /**
     * Readings from the USCCB feed, laid over a day Evangelizo filled ahead:
     * the readings are the USCCB's, the saint and reflection still Evangelizo's.
     */
    case USCCB = 'usccb';

    public function label(bool $lowercase = false): string
    {
        $label = match ($this) {
            self::MANUAL => 'Entered by the parish',
            self::EVANGELIZO => 'Evangelizo',
            self::USCCB => 'USCCB',
        };

        return $lowercase ? strtolower($label) : $label;
    }

    public function color(): string
    {
        return match ($this) {
            self::MANUAL => 'lime',
            self::EVANGELIZO => 'sky',
            self::USCCB => 'indigo',
        };
    }

    public function isFetched(): bool
    {
        return $this !== self::MANUAL;
    }
}
