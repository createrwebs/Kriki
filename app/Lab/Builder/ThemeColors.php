<?php

namespace App\Lab\Builder;

/**
 * Colour rules for a site's own brand colours. Mirrors resources/js/builder/colors.js,
 * which the Builder and the generated site use, so both sides agree on what is readable.
 */
final class ThemeColors
{
    public const HEX = '/^#[0-9a-f]{6}$/iD';

    /** WCAG AA for normal text. */
    public const MIN_CONTRAST = 4.5;

    public static function luminance(string $hex): float
    {
        $channels = array_map(function (string $pair): float {
            $c = hexdec($pair) / 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }, str_split(substr($hex, 1), 2));

        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    }

    public static function contrast(string $a, string $b): float
    {
        $la = self::luminance($a);
        $lb = self::luminance($b);

        return round((max($la, $lb) + 0.05) / (min($la, $lb) + 0.05), 2);
    }

    /** Card colour: white on a light background, a slightly lighter shade on a dark one. */
    public static function surfaceFor(string $background): string
    {
        if (self::luminance($background) >= 0.4) {
            return '#ffffff';
        }

        return '#'.implode('', array_map(
            fn (string $pair) => str_pad(dechex((int) round(hexdec($pair) + (255 - hexdec($pair)) * 0.08)), 2, '0', STR_PAD_LEFT),
            str_split(strtolower(substr($background, 1)), 2),
        ));
    }

    /**
     * Problems with a custom colour set, keyed by field (accent, background, text).
     *
     * @param  array{accent?: mixed, background?: mixed, text?: mixed}  $custom
     * @return array<string, string>
     */
    public static function problems(array $custom): array
    {
        $errors = [];
        foreach (['accent', 'background', 'text'] as $key) {
            if (! is_string($custom[$key] ?? null) || preg_match(self::HEX, $custom[$key]) !== 1) {
                $errors[$key] = 'Use a colour code like #1f6f4a.';
            }
        }
        if ($errors !== []) {
            return $errors;
        }

        $surface = self::surfaceFor($custom['background']);
        if (min(self::contrast($custom['text'], $custom['background']), self::contrast($custom['text'], $surface)) < self::MIN_CONTRAST) {
            $errors['text'] = 'This text colour is hard to read on the background. Pick a darker or lighter one.';
        }
        if (self::contrast($surface, $custom['accent']) < self::MIN_CONTRAST) {
            $errors['accent'] = 'Button text is hard to read on this accent colour. Pick a deeper one.';
        }

        return $errors;
    }
}
