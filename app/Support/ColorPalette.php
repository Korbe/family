<?php

namespace App\Support;

/**
 * Leitet aus einer frei gewählten Farbe eine lesbare Palette ab.
 * Kontraste nach WCAG 2.x, Mindestwert 4,5:1 für Text.
 */
final class ColorPalette
{
    public const MIN_CONTRAST = 4.5;

    public const DEFAULT = 'see';

    public const PRESETS = [
        'see' => ['label' => 'See', 'color' => '#1F6F8B'],
        'wald' => ['label' => 'Wald', 'color' => '#2F7D4F'],
        'himbeere' => ['label' => 'Himbeere', 'color' => '#C2255C'],
        'marille' => ['label' => 'Marille', 'color' => '#FFB067'],
        'flieder' => ['label' => 'Flieder', 'color' => '#B79CED'],
        'zitrone' => ['label' => 'Zitrone', 'color' => '#FFD84D'],
        'nacht' => ['label' => 'Nacht', 'color' => '#34407A'],
        'minze' => ['label' => 'Minze', 'color' => '#8EDCC0'],
        'ziegel' => ['label' => 'Ziegel', 'color' => '#B5472F'],
        'rose' => ['label' => 'Rose', 'color' => '#F7A8B8'],
    ];

    /** @return array{bubble_color: string, text_color: string, accent_color: string} */
    public static function derive(string $hex): array
    {
        $hex = strtoupper($hex);

        return [
            'bubble_color' => $hex,
            'text_color' => self::textOn($hex),
            'accent_color' => self::readableOnWhite($hex),
        ];
    }

    public static function textOn(string $background): string
    {
        foreach (['#FFFFFF', '#1A1D29', '#000000'] as $candidate) {
            if (self::contrast($background, $candidate) >= self::MIN_CONTRAST) {
                return $candidate;
            }
        }

        return '#000000';
    }

    /** Dunkelt die Farbe ab, bis sie als Text und Symbol auf Weiß lesbar ist. */
    public static function readableOnWhite(string $hex): string
    {
        [$r, $g, $b] = self::rgb($hex);

        for ($factor = 1.0; $factor > 0; $factor -= 0.04) {
            $candidate = sprintf('#%02X%02X%02X', $r * $factor, $g * $factor, $b * $factor);

            // 5,0 statt 4,5, damit auch der leicht getönte Seitenhintergrund reicht.
            if (self::contrast($candidate, '#FFFFFF') >= 5.0) {
                return $candidate;
            }
        }

        return '#000000';
    }

    public static function contrast(string $a, string $b): float
    {
        $la = self::luminance($a);
        $lb = self::luminance($b);

        return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
    }

    private static function luminance(string $hex): float
    {
        $channels = array_map(function (int $value): float {
            $c = $value / 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }, self::rgb($hex));

        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    }

    /** @return array{int, int, int} */
    private static function rgb(string $hex): array
    {
        return [hexdec(substr($hex, 1, 2)), hexdec(substr($hex, 3, 2)), hexdec(substr($hex, 5, 2))];
    }
}
