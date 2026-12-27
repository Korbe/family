<?php

namespace Tests\Unit;

use App\Support\ColorPalette;
use PHPUnit\Framework\TestCase;

class ColorPaletteTest extends TestCase
{
    public function test_every_color_gets_readable_text_and_accent(): void
    {
        foreach (range(0, 255, 15) as $r) {
            foreach (range(0, 255, 15) as $g) {
                foreach (range(0, 255, 15) as $b) {
                    $palette = ColorPalette::derive(sprintf('#%02x%02x%02x', $r, $g, $b));
                    $this->assertGreaterThanOrEqual(4.5, ColorPalette::contrast($palette['bubble_color'], $palette['text_color']));
                    $this->assertGreaterThanOrEqual(4.5, ColorPalette::contrast($palette['accent_color'], '#F1F3F8'));
                }
            }
        }
    }
}
