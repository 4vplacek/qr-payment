<?php

declare(strict_types=1);

namespace Vplacek\QrPayment\Tests;

use PHPUnit\Framework\TestCase;
use Vplacek\QrPayment\PaymentData;
use Vplacek\QrPayment\Qr\QrRenderer;

final class QrRendererTest extends TestCase
{
    private function payment(): PaymentData
    {
        return (new PaymentData())
            ->setIban('CZ6508000000192000145399')
            ->setAmount('250.00')
            ->setRecipientName('Petr Novak');
    }

    public function testRendersPng(): void
    {
        $png = QrRenderer::fromSpayd($this->payment())->png();

        self::assertStringStartsWith("\x89PNG", $png);
    }

    public function testRendersSvg(): void
    {
        $svg = QrRenderer::fromSpayd($this->payment())->svg();

        self::assertStringContainsString('<svg', $svg);
    }

    public function testPngDataUri(): void
    {
        $uri = QrRenderer::fromString('SPD*1.0*ACC:CZ6508000000192000145399')->pngDataUri();

        self::assertStringStartsWith('data:image/png;base64,', $uri);
    }

    public function testFactoryWrapsSerializerOutput(): void
    {
        $renderer = QrRenderer::fromSpayd($this->payment());

        self::assertStringStartsWith('SPD*1.0*', $renderer->getPayload());
    }
}
