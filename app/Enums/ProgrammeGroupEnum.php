<?php

namespace App\Enums;

use App\Traits\WithEnumHelpers;

/**
 * The sections of the parish programme, in the order the public page lists
 * them. Confession and adoration also feed the Mass times page and the
 * homepage's "today" box - see isDevotion().
 */
enum ProgrammeGroupEnum: string
{
    use WithEnumHelpers;

    case CONFESSION = 'confession';
    case ADORATION = 'adoration';
    case CATECHISM = 'catechism';
    case BIBLE_STUDY = 'bible_study';
    case HEALING = 'healing';
    case MARRIAGE = 'marriage';
    case FORMATION = 'formation';
    case OTHER = 'other';

    public function label(bool $lowercase = false): string
    {
        $label = match ($this) {
            self::CONFESSION => 'Confession',
            self::ADORATION => 'Adoration & devotions',
            self::CATECHISM => 'Catechism classes',
            self::BIBLE_STUDY => 'Bible study',
            self::HEALING => 'Healing service',
            self::MARRIAGE => 'Marriage course',
            self::FORMATION => 'Formation & discipleship',
            self::OTHER => 'Other programmes',
        };

        return $lowercase ? strtolower($label) : $label;
    }

    /**
     * Shown with the Mass times and in the homepage's "today" box.
     */
    public function isDevotion(): bool
    {
        return $this === self::CONFESSION || $this === self::ADORATION;
    }

    public function icon(): string
    {
        return match ($this) {
            self::CONFESSION => 'chat-bubble-left-right',
            self::ADORATION => 'sparkles',
            self::CATECHISM => 'academic-cap',
            self::BIBLE_STUDY => 'book-open',
            self::HEALING => 'heart',
            self::MARRIAGE => 'users',
            self::FORMATION => 'light-bulb',
            self::OTHER => 'calendar-days',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::CONFESSION => 'purple',
            self::ADORATION => 'amber',
            self::CATECHISM => 'blue',
            self::BIBLE_STUDY => 'green',
            self::HEALING => 'red',
            self::MARRIAGE => 'pink',
            self::FORMATION => 'sky',
            self::OTHER => 'zinc',
        };
    }
}
