<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * WCAG 2 contrast between two #RRGGBB colours. 4.5:1 is the minimum for
 * normal text (AA); 3:1 for large text and essential graphics.
 */
final class ColorContrast
{
    public const TEXT_MINIMUM = 4.5;

    public const GRAPHIC_MINIMUM = 3.0;

    public static function ratio(string $first, string $second): float
    {
        $lighter = max(self::luminance($first), self::luminance($second));
        $darker = min(self::luminance($first), self::luminance($second));

        return round(($lighter + 0.05) / ($darker + 0.05), 2);
    }

    /**
     * The more readable of white or near-black text on a background.
     */
    public static function readableTextOn(string $background, string $dark = '#10241c'): string
    {
        return self::ratio($background, '#ffffff') >= self::ratio($background, $dark) ? '#ffffff' : $dark;
    }

    public static function luminance(string $hex): float
    {
        if (! preg_match('/^#([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})$/i', $hex, $matches)) {
            throw new InvalidArgumentException("[{$hex}] is not a #RRGGBB colour.");
        }

        [$red, $green, $blue] = array_map(function (string $channel): float {
            $value = hexdec($channel) / 255;

            return $value <= 0.04045 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        }, array_slice($matches, 1));

        return 0.2126 * $red + 0.7152 * $green + 0.0722 * $blue;
    }
}
