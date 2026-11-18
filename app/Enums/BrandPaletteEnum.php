<?php

namespace App\Enums;

use App\Traits\WithEnumHelpers;

/**
 * The colour pairs an install can start from, one per case.
 *
 * Every pair was chosen so the primary carries white button text and the
 * secondary carries white headings and footers. A custom pair can be anything,
 * which is why BrandColorService still works out the button text for itself.
 */
enum BrandPaletteEnum: string
{
    use WithEnumHelpers;

    case GOLD_NAVY = 'gold-navy';
    case MAROON_CHARCOAL = 'maroon-charcoal';
    case MARIAN_BLUE = 'marian-blue';
    case GREEN_GOLD = 'green-gold';
    case PURPLE_PLUM = 'purple-plum';
    case CUSTOM = 'custom';

    public function label(bool $lowercase = false): string
    {
        $label = match ($this) {
            self::GOLD_NAVY => 'Gold and navy',
            self::MAROON_CHARCOAL => 'Maroon and charcoal',
            self::MARIAN_BLUE => 'Marian blue',
            self::GREEN_GOLD => 'Green and forest',
            self::PURPLE_PLUM => 'Purple and plum',
            self::CUSTOM => 'Custom',
        };

        return $lowercase ? strtolower($label) : $label;
    }

    /**
     * Buttons, links, highlights. Anchored at the 500 shade.
     */
    public function primary(): ?string
    {
        return match ($this) {
            self::GOLD_NAVY => '#d19526',
            self::MAROON_CHARCOAL => '#9b1c31',
            self::MARIAN_BLUE => '#2f6fb5',
            self::GREEN_GOLD => '#2f8a57',
            self::PURPLE_PLUM => '#7442a8',
            self::CUSTOM => null,
        };
    }

    /**
     * Headings, the footer, the dark panels. Anchored at the 900 shade.
     */
    public function secondary(): ?string
    {
        return match ($this) {
            self::GOLD_NAVY => '#13294a',
            self::MAROON_CHARCOAL => '#1f2430',
            self::MARIAN_BLUE => '#0f2a47',
            self::GREEN_GOLD => '#14301f',
            self::PURPLE_PLUM => '#24163a',
            self::CUSTOM => null,
        };
    }

    public function isCustom(): bool
    {
        return $this === self::CUSTOM;
    }

    /**
     * Every preset except Custom, which has no colours of its own.
     *
     * @return list<self>
     */
    public static function presets(): array
    {
        return array_values(array_filter(self::cases(), fn (self $palette) => ! $palette->isCustom()));
    }
}
