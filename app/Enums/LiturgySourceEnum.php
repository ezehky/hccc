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

    public function label(bool $lowercase = false): string
    {
        $label = match ($this) {
            self::MANUAL => 'Entered by the parish',
            self::EVANGELIZO => 'Evangelizo',
        };

        return $lowercase ? strtolower($label) : $label;
    }

    public function color(): string
    {
        return match ($this) {
            self::MANUAL => 'lime',
            self::EVANGELIZO => 'sky',
        };
    }

    public function isFetched(): bool
    {
        return $this !== self::MANUAL;
    }
}
