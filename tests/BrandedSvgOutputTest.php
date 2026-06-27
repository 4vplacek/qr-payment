<?php

declare(strict_types=1);

namespace Vplacek\QrPayment\Tests;

use PHPUnit\Framework\TestCase;
use Vplacek\QrPayment\Qr\BrandedSvgOutput;

final class BrandedSvgOutputTest extends TestCase
{
    private const PAYLOAD = 'SPD*1.0*ACC:CZ6508000000192000145399*AM:250.00';

    public function testQrPlatbaHasFrameAndLabel(): void
    {
        $svg = BrandedSvgOutput::qrPlatba(self::PAYLOAD)->svg();

        self::assertStringStartsWith('<svg', $svg);
        // Rámeček = obrysový rect se stroke.
        self::assertStringContainsString('stroke="#000000"', $svg);
        // Textový popisek.
        self::assertStringContainsString('>QR platba</text>', $svg);
        self::assertStringContainsString('font-weight="bold"', $svg);
    }

    public function testQrPlatbaCustomLabel(): void
    {
        $svg = BrandedSvgOutput::qrPlatba(self::PAYLOAD, 'Zaplať & jdi')->svg();

        // XML escapování ampersandu.
        self::assertStringContainsString('Zaplať &amp; jdi</text>', $svg);
    }

    public function testPaymeEmbedsLogo(): void
    {
        $svg = BrandedSvgOutput::payme(self::PAYLOAD)->svg();

        // Vnořené <svg> s viewBoxem loga.
        self::assertStringContainsString('viewBox="0 0 112.91 40"', $svg);
        // Logo přebarveno z bílé na tmavou.
        self::assertStringContainsString('#2d2d2d', $svg);
        self::assertStringNotContainsString('#ffffff" />', $svg);
        // Žádný rámeček ani textový popisek.
        self::assertStringNotContainsString('<text', $svg);
    }

    public function testPlainHasNoBranding(): void
    {
        $svg = BrandedSvgOutput::plain(self::PAYLOAD)->svg();

        self::assertStringNotContainsString('<text', $svg);
        self::assertStringNotContainsString('stroke=', $svg);
        self::assertStringContainsString('<path d=', $svg);
    }

    public function testDataUri(): void
    {
        $uri = BrandedSvgOutput::qrPlatba(self::PAYLOAD)->svgDataUri();

        self::assertStringStartsWith('data:image/svg+xml;base64,', $uri);
    }

    public function testProducesWellFormedXml(): void
    {
        foreach ([
            BrandedSvgOutput::qrPlatba(self::PAYLOAD)->svg(),
            BrandedSvgOutput::payme(self::PAYLOAD)->svg(),
            BrandedSvgOutput::plain(self::PAYLOAD)->svg(),
        ] as $svg) {
            self::assertInstanceOf(\SimpleXMLElement::class, new \SimpleXMLElement($svg));
        }
    }
}
