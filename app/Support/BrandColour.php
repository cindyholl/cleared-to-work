<?php

namespace App\Support;

class BrandColour
{
    public const MIN_CONTRAST_ON_WHITE = 3.0;

    public static function normalize(string $colour): string
    {
        return strtolower($colour);
    }

    public static function isPaleOnWhite(string $colour): bool
    {
        return self::contrast($colour, '#ffffff') < self::MIN_CONTRAST_ON_WHITE;
    }

    /**
     * @return array{colour: string, darkened: bool}
     */
    public static function visibleOnWhite(string $colour): array
    {
        $colour = self::normalize($colour);
        $darkened = false;

        while (self::isPaleOnWhite($colour) && $colour !== '#000000') {
            $colour = self::darken($colour);
            $darkened = true;
        }

        return [
            'colour' => $colour,
            'darkened' => $darkened,
        ];
    }

    public static function foreground(string $colour): string
    {
        $white = self::contrast($colour, '#ffffff');
        $black = self::contrast($colour, '#000000');

        return $white >= $black ? '#ffffff' : '#000000';
    }

    public static function contrast(string $first, string $second): float
    {
        $lighter = max(self::luminance($first), self::luminance($second));
        $darker = min(self::luminance($first), self::luminance($second));

        return ($lighter + 0.05) / ($darker + 0.05);
    }

    private static function darken(string $colour): string
    {
        [$red, $green, $blue] = self::rgb($colour);

        return sprintf(
            '#%02x%02x%02x',
            (int) floor($red * 0.85),
            (int) floor($green * 0.85),
            (int) floor($blue * 0.85),
        );
    }

    private static function luminance(string $colour): float
    {
        [$red, $green, $blue] = self::rgb($colour);

        return 0.2126 * self::channel($red)
            + 0.7152 * self::channel($green)
            + 0.0722 * self::channel($blue);
    }

    private static function channel(int $value): float
    {
        $channel = $value / 255;

        return $channel <= 0.03928
            ? $channel / 12.92
            : (($channel + 0.055) / 1.055) ** 2.4;
    }

    /**
     * @return array{0: int, 1: int, 2: int}
     */
    private static function rgb(string $colour): array
    {
        $hex = ltrim(self::normalize($colour), '#');

        return [
            hexdec(substr($hex, 0, 2)),
            hexdec(substr($hex, 2, 2)),
            hexdec(substr($hex, 4, 2)),
        ];
    }
}
