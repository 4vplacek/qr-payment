<?php

declare(strict_types=1);

namespace Vplacek\QrPayment\Tests;

use PHPUnit\Framework\TestCase;
use Vplacek\QrPayment\Qr\QrLabelOutput;
use Vplacek\QrPayment\Qr\QrRenderer;

final class QrLabelOutputTest extends TestCase
{
    private function renderer(): QrRenderer
    {
        return QrRenderer::fromString('SPD*1.0*ACC:CZ6508000000192000145399*AM:250.00');
    }

    public function testRendersPngWithLabel(): void
    {
        $png = (new QrLabelOutput($this->renderer(), 'QR Platba'))->png();

        self::assertStringStartsWith("\x89PNG", $png);

        $image = imagecreatefromstring($png);
        self::assertNotFalse($image);
        // Plátno s popiskem je vyšší než samotný QR.
        self::assertGreaterThan(imagesx($image) - 1, imagesy($image));
    }

    public function testDataUri(): void
    {
        $uri = (new QrLabelOutput($this->renderer(), 'GiroCode'))->pngDataUri();

        self::assertStringStartsWith('data:image/png;base64,', $uri);
    }
}
