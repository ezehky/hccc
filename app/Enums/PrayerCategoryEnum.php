<?php

namespace App\Enums;

use App\Traits\WithEnumHelpers;

/**
 * The sections of the prayer book. The order of the cases is the order the
 * public page lists them in: the everyday prayers first, because they are
 * what the Rosary, the Stations and the Mass are built from.
 */
enum PrayerCategoryEnum: string
{
    use WithEnumHelpers;

    case ESSENTIAL = 'essential';
    case MASS = 'mass';
    case ROSARY = 'rosary';
    case BENEDICTION = 'benediction';
    case STATIONS = 'stations';
    case PENANCE = 'penance';
    case MARIAN = 'marian';
    case DEVOTION = 'devotion';

    public function isRosary(): bool
    {
        return $this === self::ROSARY;
    }

    public function label(bool $lowercase = false): string
    {
        $label = match ($this) {
            self::ESSENTIAL => 'Everyday prayers',
            self::MASS => 'The Order of Mass',
            self::ROSARY => 'The Holy Rosary',
            self::BENEDICTION => 'Benediction',
            self::STATIONS => 'Stations of the Cross',
            self::PENANCE => 'Confession & contrition',
            self::MARIAN => 'Prayers to Our Lady',
            self::DEVOTION => 'Devotions & litanies',
        };

        return $lowercase ? strtolower($label) : $label;
    }

    /**
     * The line under the section heading on the public page.
     */
    public function description(): string
    {
        return match ($this) {
            self::ESSENTIAL => 'The prayers every Catholic knows by heart, for morning, night and the day between.',
            self::MASS => 'The parts of the Mass in order, with the people\'s responses.',
            self::ROSARY => 'How to pray the Rosary, and the mysteries for each day of the week.',
            self::BENEDICTION => 'Exposition and Benediction of the Most Blessed Sacrament.',
            self::STATIONS => 'The Way of the Cross, prayed especially on the Fridays of Lent.',
            self::PENANCE => 'Preparing for the Sacrament of Reconciliation, and the Act of Contrition.',
            self::MARIAN => 'Prayers asking the intercession of the Blessed Virgin Mary.',
            self::DEVOTION => 'Chaplets, litanies and other devotions of the Church.',
        };
    }
}
