<?php

namespace App\Services;

use App\Enums\BrandPaletteEnum;
use Illuminate\Container\Attributes\Singleton;

/**
 * The site's two brand colours, and the shades the stylesheet is drawn from.
 *
 * Tailwind v4 compiles `bg-brand-500` to `var(--color-brand-500)`, not to a hex,
 * so the whole interface can be recoloured without a rebuild: the base layout
 * prints the variables this service works out, after the compiled stylesheet,
 * and every brand-* and navy-* utility follows. One build serves every install;
 * the colours are data, like the site name.
 *
 * An administrator picks one hex per role. The other ten shades are derived in
 * OKLCH, which keeps a ramp even to the eye where stepping RGB would not: the
 * chosen hex lands exactly on its anchor shade, lighter shades climb towards
 * white and darker ones fall towards black, with the chroma eased off at both
 * ends so a 50 reads as a tint rather than a pastel of the full colour.
 */
#[Singleton]
class BrandColorService
{
    public const SHADES = [50, 100, 200, 300, 400, 500, 600, 700, 800, 900, 950];

    /**
     * The shade the chosen hex is placed on, per role. The primary is a button
     * colour, so it sits mid-ramp; the secondary is an ink, so it sits near the
     * dark end where headings and the footer read it from.
     */
    public const ANCHORS = ['primary' => 500, 'secondary' => 900];

    /**
     * The CSS variable prefix each role writes, matching the scales in app.css.
     */
    private const PREFIXES = ['primary' => 'brand', 'secondary' => 'navy'];

    /**
     * An even OKLCH lightness curve across the shades, close to Tailwind's own.
     * Never used as is: scale() bends it so the anchor sits on the chosen colour.
     */
    private const LIGHTNESS = [
        50 => 0.975, 100 => 0.945, 200 => 0.89, 300 => 0.82, 400 => 0.745, 500 => 0.665,
        600 => 0.575, 700 => 0.49, 800 => 0.415, 900 => 0.345, 950 => 0.26,
    ];

    private array $scales = [];

    private ?string $styles = null;

    // |||||||||||||||||||||||||||||||||||||||||||||||||||||||||||
    // PUBLIC

    /**
     * The two hexes in force. A preset is read from the enum rather than from the
     * stored copy, so a preset tuned in code reaches every install using it; only
     * Custom reads the stored hexes. Anything unreadable falls back to the first
     * preset rather than painting the site with nothing.
     *
     * @return array{palette: BrandPaletteEnum, primary: string, secondary: string}
     */
    public function palette(): array
    {
        $stored = (array) kSiteConfig('brand', default: []);
        $palette = BrandPaletteEnum::tryFrom((string) data_get($stored, 'palette')) ?? BrandPaletteEnum::GOLD_NAVY;
        $fallback = BrandPaletteEnum::GOLD_NAVY;

        if ($palette->isCustom()) {
            return [
                'palette' => $palette,
                'primary' => $this->normalize(data_get($stored, 'primary')) ?? $fallback->primary(),
                'secondary' => $this->normalize(data_get($stored, 'secondary')) ?? $fallback->secondary(),
            ];
        }

        return [
            'palette' => $palette,
            'primary' => $palette->primary(),
            'secondary' => $palette->secondary(),
        ];
    }

    /**
     * One shade of one role as a hex, for the places a CSS variable cannot reach:
     * email, which most clients render without custom properties.
     *
     * "primary-text" is the text colour for a primary button, from foreground().
     */
    public function color(string $role = 'primary', int $shade = 500): string
    {
        if ($role === 'primary-text') {
            return $this->foreground($this->palette()['primary']);
        }

        $hex = $this->palette()[$role] ?? $this->palette()['primary'];

        return $this->scale($hex, self::ANCHORS[$role] ?? 500)[$shade] ?? $hex;
    }

    /**
     * The text colour a button filled with this hex should use.
     *
     * White unless white clearly fails. The approved designs put white on a mid
     * gold, which is only about 2.6:1, so holding every preset to 4.5 would flip
     * the house look to dark text; below 2.2 (yellows, pale custom picks) white is
     * unreadable, and the darkest shade of the same colour is used instead.
     */
    public function foreground(string $hex): string
    {
        return $this->contrast($hex, '#ffffff') >= 2.2
            ? '#ffffff'
            : $this->scale($hex, 500)[950];
    }

    /**
     * Eleven shades for one colour, keyed 50 to 950, with the colour itself on
     * the anchor.
     *
     * @return array<int, string>
     */
    public function scale(string $hex, int $anchor = 500): array
    {
        $hex = $this->normalize($hex) ?? BrandPaletteEnum::GOLD_NAVY->primary();
        $memo = "{$hex}:{$anchor}";

        if (isset($this->scales[$memo])) {
            return $this->scales[$memo];
        }

        [$baseL, $baseC, $hue] = $this->toOklch($hex);
        $curve = self::LIGHTNESS[$anchor];
        $white = self::LIGHTNESS[50];

        $scale = [];
        foreach (self::SHADES as $shade) {
            if ($shade === $anchor) {
                $scale[$shade] = $hex;

                continue;
            }

            // Lighter shades cover the same share of the way to white that the
            // even curve does from the anchor; darker ones keep the curve's ratio
            // to the anchor. Checked against the hand-tuned gold and navy in
            // app.css, this lands within a couple of hundredths of both.
            $lightness = $shade < $anchor
                ? $baseL + ($white - $baseL) * (self::LIGHTNESS[$shade] - $curve) / max($white - $curve, 0.01)
                : $baseL * self::LIGHTNESS[$shade] / $curve;

            // Chroma eases off towards both ends, so a 50 is a tint rather than a
            // pastel and a 950 a deep shade, not mud. A dark anchor such as a navy
            // holds little chroma only because it is dark, so its mid shades may
            // take as much more as their lightness has room for — otherwise the
            // ramp above a navy fades to grey.
            $chroma = $shade < $anchor
                ? $baseC * min(1, ((1 - $lightness) / 0.25) ** 0.8) * max(1, $this->chromaRoom($lightness) / max($this->chromaRoom($baseL), 0.05))
                : $baseC * ($lightness / max($baseL, 0.01)) ** 0.9;

            $scale[$shade] = $this->fromOklch($lightness, min($chroma, 0.37), $hue);
        }

        return $this->scales[$memo] = $scale;
    }

    /**
     * The <style> body the base layout prints after the compiled stylesheet.
     *
     * Empty for the pair app.css was compiled with: those ramps were tuned by
     * hand against the approved designs, and printing generated ones over them
     * would shift every shade but the anchors for no reason.
     *
     * Unlayered, so it outranks the @layer theme rules in app.css whatever their
     * specificity. That is also why the dark accent text is restated here: the
     * stylesheet's `.dark` value lives in a layer and would otherwise lose to the
     * light one printed below.
     */
    public function styles(): string
    {
        if ($this->styles !== null) {
            return $this->styles;
        }

        $palette = $this->palette();
        $compiled = BrandPaletteEnum::GOLD_NAVY;

        if ($palette['primary'] === $compiled->primary() && $palette['secondary'] === $compiled->secondary()) {
            return $this->styles = '';
        }

        $variables = [];
        foreach (self::PREFIXES as $role => $prefix) {
            foreach ($this->scale($palette[$role], self::ANCHORS[$role]) as $shade => $hex) {
                $variables[] = "--color-{$prefix}-{$shade}:{$hex}";
            }
        }
        $variables[] = '--color-accent-foreground:'.$this->foreground($palette['primary']);

        return $this->styles = ':root{'.implode(';', $variables).'}'
            .'.dark{--color-accent-foreground:var(--color-brand-950)}';
    }

    /**
     * "#abc", "abc", "#AABBCC" and "aabbcc" all become "#aabbcc"; anything else is null.
     */
    public function normalize(mixed $hex): ?string
    {
        $hex = strtolower(ltrim(trim((string) $hex), '#'));

        if (preg_match('/^[0-9a-f]{3}$/', $hex)) {
            $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        }

        return preg_match('/^[0-9a-f]{6}$/', $hex) ? "#{$hex}" : null;
    }

    /**
     * WCAG contrast ratio between two hexes, 1 to 21.
     */
    public function contrast(string $first, string $second): float
    {
        $a = $this->luminance($first);
        $b = $this->luminance($second);

        return (max($a, $b) + 0.05) / (min($a, $b) + 0.05);
    }

    // |||||||||||||||||||||||||||||||||||||||||||||||||||||||||||
    // PRIVATE

    /**
     * A rough measure of how much chroma sRGB can hold at a lightness: none at
     * black or white, most in the middle. Only ever used as a ratio.
     */
    private function chromaRoom(float $lightness): float
    {
        return sin(M_PI * max(0.0, min(1.0, $lightness)));
    }

    private function luminance(string $hex): float
    {
        [$r, $g, $b] = array_map(fn ($channel) => $this->toLinear($channel), $this->toRgb($hex));

        return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
    }

    /**
     * @return array{0: float, 1: float, 2: float} sRGB channels, 0 to 1
     */
    private function toRgb(string $hex): array
    {
        $hex = ltrim($this->normalize($hex) ?? '#000000', '#');

        return [hexdec(substr($hex, 0, 2)) / 255, hexdec(substr($hex, 2, 2)) / 255, hexdec(substr($hex, 4, 2)) / 255];
    }

    private function toLinear(float $channel): float
    {
        return $channel <= 0.04045 ? $channel / 12.92 : (($channel + 0.055) / 1.055) ** 2.4;
    }

    private function fromLinear(float $channel): float
    {
        return $channel <= 0.0031308 ? $channel * 12.92 : 1.055 * ($channel ** (1 / 2.4)) - 0.055;
    }

    /**
     * @return array{0: float, 1: float, 2: float} lightness, chroma, hue in radians
     */
    private function toOklch(string $hex): array
    {
        [$r, $g, $b] = array_map(fn ($channel) => $this->toLinear($channel), $this->toRgb($hex));

        $l = (0.4122214708 * $r + 0.5363325363 * $g + 0.0514459929 * $b) ** (1 / 3);
        $m = (0.2119034982 * $r + 0.6806995451 * $g + 0.1073969566 * $b) ** (1 / 3);
        $s = (0.0883024619 * $r + 0.2817188376 * $g + 0.6299787005 * $b) ** (1 / 3);

        $lightness = 0.2104542553 * $l + 0.7936177850 * $m - 0.0040720468 * $s;
        $a = 1.9779984951 * $l - 2.4285922050 * $m + 0.4505937099 * $s;
        $bb = 0.0259040371 * $l + 0.7827717662 * $m - 0.8086757660 * $s;

        return [$lightness, sqrt($a * $a + $bb * $bb), atan2($bb, $a)];
    }

    /**
     * Back to a hex, giving up chroma until the colour fits inside sRGB. A
     * clamped channel would shift the hue instead; less saturation keeps it.
     */
    private function fromOklch(float $lightness, float $chroma, float $hue): string
    {
        $lightness = max(0.0, min(1.0, $lightness));
        $rgb = $this->oklchToLinear($lightness, $chroma, $hue);

        if (! $this->inGamut($rgb)) {
            $low = 0.0;
            $high = $chroma;
            for ($step = 0; $step < 20; $step++) {
                $middle = ($low + $high) / 2;
                $this->inGamut($this->oklchToLinear($lightness, $middle, $hue)) ? $low = $middle : $high = $middle;
            }
            $rgb = $this->oklchToLinear($lightness, $low, $hue);
        }

        return '#'.implode('', array_map(
            fn ($channel) => str_pad(dechex((int) round(max(0, min(1, $this->fromLinear(max(0, $channel)))) * 255)), 2, '0', STR_PAD_LEFT),
            $rgb,
        ));
    }

    /**
     * @return array{0: float, 1: float, 2: float} linear sRGB
     */
    private function oklchToLinear(float $lightness, float $chroma, float $hue): array
    {
        $a = $chroma * cos($hue);
        $b = $chroma * sin($hue);

        $l = ($lightness + 0.3963377774 * $a + 0.2158037573 * $b) ** 3;
        $m = ($lightness - 0.1055613458 * $a - 0.0638541728 * $b) ** 3;
        $s = ($lightness - 0.0894841775 * $a - 1.2914855480 * $b) ** 3;

        return [
            4.0767416621 * $l - 3.3077115913 * $m + 0.2309699292 * $s,
            -1.2684380046 * $l + 2.6097574011 * $m - 0.3413193965 * $s,
            -0.0041960863 * $l - 0.7034186147 * $m + 1.7076147010 * $s,
        ];
    }

    private function inGamut(array $rgb): bool
    {
        foreach ($rgb as $channel) {
            if ($channel < -0.0001 || $channel > 1.0001) {
                return false;
            }
        }

        return true;
    }
}
