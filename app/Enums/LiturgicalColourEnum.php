<?php

namespace App\Enums;

use App\Traits\WithEnumHelpers;

/**
 * The vestment colour of a liturgical day. The public month grid tints a day by
 * it, always beside the day's title, so the colour is never the only signal.
 */
enum LiturgicalColourEnum: string
{
    use WithEnumHelpers;

    case GREEN = 'green';

    case WHITE = 'white';

    case RED = 'red';

    case VIOLET = 'violet';

    case ROSE = 'rose';

    case BLACK = 'black';

    public function label(bool $lowercase = false): string
    {
        $label = match ($this) {
            self::GREEN => 'Green',
            self::WHITE => 'White',
            self::RED => 'Red',
            self::VIOLET => 'Violet',
            self::ROSE => 'Rose',
            self::BLACK => 'Black',
        };

        return $lowercase ? strtolower($label) : $label;
    }

    public function color(): string
    {
        return match ($this) {
            self::GREEN => 'green',
            self::WHITE => 'zinc',
            self::RED => 'red',
            self::VIOLET => 'violet',
            self::ROSE => 'pink',
            self::BLACK => 'zinc',
        };
    }

    /**
     * The tint a calendar cell is filled with. Classes written out whole so
     * Tailwind finds them; white is a gold tint, as white on white would vanish.
     */
    public function tint(): string
    {
        return match ($this) {
            self::GREEN => 'bg-green-50 text-green-900 border-green-200',
            self::WHITE => 'bg-brand-50 text-brand-900 border-brand-200',
            self::RED => 'bg-red-50 text-red-800 border-red-200',
            self::VIOLET => 'bg-violet-50 text-violet-900 border-violet-200',
            self::ROSE => 'bg-pink-50 text-pink-900 border-pink-200',
            self::BLACK => 'bg-slate-100 text-slate-900 border-slate-300',
        };
    }
}
