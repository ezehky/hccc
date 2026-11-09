<?php

namespace App\Enums;

use App\Traits\WithEnumHelpers;

/**
 * The sections of "Learn the faith". The order of the cases is the order the
 * public page lists them in: the catechism first, because everything after it
 * is that catechism opened out.
 *
 * Church history here is the wider Church's. The parish's own milestones are
 * HistoryMilestone, on the About pages.
 */
enum TeachingCategoryEnum: string
{
    use WithEnumHelpers;

    case CATECHISM = 'catechism';
    case SACRAMENTS = 'sacraments';
    case DOCTRINE = 'doctrine';
    case HISTORY = 'history';
    case SAINTS = 'saints';
    case SEASONS = 'seasons';

    public function label(bool $lowercase = false): string
    {
        $label = match ($this) {
            self::CATECHISM => 'Catechism',
            self::SACRAMENTS => 'The sacraments explained',
            self::DOCTRINE => 'Church teaching',
            self::HISTORY => 'Church history',
            self::SAINTS => 'Our Lady & the saints',
            self::SEASONS => 'The liturgical year',
        };

        return $lowercase ? strtolower($label) : $label;
    }

    /**
     * The line under the section heading on the public page.
     */
    public function description(): string
    {
        return match ($this) {
            self::CATECHISM => 'The faith in short questions and answers, a lesson at a time.',
            self::SACRAMENTS => 'What each sacrament is, and what it does. For the parish\'s requirements, see the Sacraments pages.',
            self::DOCTRINE => 'The Creed, the Commandments, and the Church\'s moral and social teaching.',
            self::HISTORY => 'The story of the Church, from the Apostles to the Church in Nigeria today.',
            self::SAINTS => 'The Blessed Virgin Mary and the saints who show us the way.',
            self::SEASONS => 'Advent, Christmas, Lent, Easter and the feasts - what they mean and how we keep them.',
        };
    }
}
