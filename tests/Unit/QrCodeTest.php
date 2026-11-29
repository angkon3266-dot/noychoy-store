<?php

namespace Tests\Unit;

use App\Support\QrCode;
use PHPUnit\Framework\TestCase;

/**
 * The thank-you card's QR encoder, pinned against an independent encoder
 * (segno 1.x, error level M, mask 2) module for module.
 */
class QrCodeTest extends TestCase
{
    protected function rows(array $matrix): array
    {
        return array_map(fn ($r) => implode('', array_map(fn ($c) => $c ? '1' : '0', $r)), $matrix);
    }

    public function test_it_matches_a_reference_encoder_module_for_module(): void
    {
        $expected = preg_split('/\R/', trim(file_get_contents(__DIR__.'/../Fixtures/qr-v4-mask2.txt')));

        $this->assertSame($expected, $this->rows(
            QrCode::matrix('https://noychoy.com/r/10299/0123456789abcdef/342?src=card&x=ab', 2)
        ));
    }

    public function test_a_card_link_stays_small_enough_to_scan_at_15mm(): void
    {
        // Version 4 = 33 modules: 0.45 mm each at 15 mm with the quiet zone.
        $matrix = QrCode::matrix('https://noychoy.com/r/10299/0123456789abcdef/342');
        $this->assertCount(33, $matrix);
    }

    public function test_the_svg_is_self_contained(): void
    {
        $svg = QrCode::svg('https://noychoy.com/r/10299/0123456789abcdef');

        $this->assertStringStartsWith('<svg', $svg);
        $this->assertStringContainsString('viewBox="0 0 37 37"', $svg); // v4 (33) + 2 × 2 quiet
        $this->assertLessThan(5000, strlen($svg));
    }

    public function test_text_too_long_for_a_card_is_refused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        QrCode::matrix(str_repeat('x', 300));
    }
}
