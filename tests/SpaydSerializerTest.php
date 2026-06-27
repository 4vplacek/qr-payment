<?php

declare(strict_types=1);

namespace Vplacek\QrPayment\Tests;

use PHPUnit\Framework\TestCase;
use Vplacek\QrPayment\Exception\InvalidPaymentDataException;
use Vplacek\QrPayment\PaymentData;
use Vplacek\QrPayment\Serializer\SpaydSerializer;

final class SpaydSerializerTest extends TestCase
{
    private function basePayment(): PaymentData
    {
        return (new PaymentData())
            ->setIban('CZ6508000000192000145399')
            ->setAmount('250.00')
            ->setCurrency('CZK')
            ->setVariableSymbol('123456')
            ->setRecipientName('Petr Novák')
            ->setMessage('Faktura 2026/001');
    }

    public function testProducesCanonicalSpaydString(): void
    {
        $result = (new SpaydSerializer())->serialize($this->basePayment());

        self::assertStringStartsWith('SPD*1.0*', $result);
        self::assertStringContainsString('ACC:CZ6508000000192000145399', $result);
        self::assertStringContainsString('AM:250.00', $result);
        self::assertStringContainsString('CC:CZK', $result);
        self::assertStringContainsString('X-VS:123456', $result);
        self::assertStringContainsString('RN:PETR NOVAK', $result);
    }

    public function testStripsDiacriticsAndUppercases(): void
    {
        $payment = (new PaymentData())
            ->setIban('CZ6508000000192000145399')
            ->setRecipientName('Žluťoučký kůň');

        $result = (new SpaydSerializer())->serialize($payment);

        self::assertStringContainsString('RN:ZLUTOUCKY KUN', $result);
    }

    public function testEscapesAsterisk(): void
    {
        $payment = (new PaymentData())
            ->setInstantPayment(false)
            ->setIban('CZ6508000000192000145399')
            ->setMessage('a*b');

        $result = (new SpaydSerializer())->serialize($payment);

        self::assertStringContainsString('MSG:A%2AB', $result);
        // Hvězdička jen jako oddělovač segmentů (ACC, CC, MSG).
        self::assertSame(4, substr_count($result, '*'));
    }

    public function testTruncatesMessageFromLeft(): void
    {
        $payment = (new PaymentData())
            ->setIban('CZ6508000000192000145399')
            ->setMessage(str_repeat('A', 55) . 'KEPT_RIGHT_END');

        $result = (new SpaydSerializer())->serialize($payment);

        // 55+14 = 69 znaků, ořez zleva na 60 → pravý konec zprávy zůstává.
        self::assertSame(1, preg_match('/MSG:([^*]*)/', $result, $m));
        self::assertSame(60, strlen($m[1] ?? ''));
        self::assertStringEndsWith('KEPT_RIGHT_END', $m[1] ?? '');
    }

    public function testInstantPaymentIsDefault(): void
    {
        $result = (new SpaydSerializer())->serialize(
            (new PaymentData())->setIban('CZ6508000000192000145399'),
        );

        self::assertStringContainsString('*PT:IP', $result);
    }

    public function testInstantPaymentCanBeDisabled(): void
    {
        $result = (new SpaydSerializer())->serialize(
            (new PaymentData())
                ->setInstantPayment(false)
                ->setIban('CZ6508000000192000145399'),
        );

        self::assertStringNotContainsString('PT:', $result);
    }

    public function testExplicitPaymentTypeOverridesInstant(): void
    {
        $result = (new SpaydSerializer())->serialize(
            (new PaymentData())
                ->setIban('CZ6508000000192000145399')
                ->setPaymentType('STD'),
        );

        self::assertStringContainsString('PT:STD', $result);
        self::assertStringNotContainsString('PT:IP', $result);
    }

    public function testAppendsBicToAcc(): void
    {
        $payment = (new PaymentData())
            ->setIban('CZ6508000000192000145399')
            ->setBic('GIBACZPX');

        $result = (new SpaydSerializer())->serialize($payment);

        self::assertStringContainsString('ACC:CZ6508000000192000145399+GIBACZPX', $result);
    }

    public function testOptionalCrc32(): void
    {
        $result = (new SpaydSerializer(withCrc32: true))->serialize($this->basePayment());

        self::assertMatchesRegularExpression('/\*CRC32:[0-9A-F]{8}$/', $result);
    }

    public function testRequiresIban(): void
    {
        $this->expectException(InvalidPaymentDataException::class);
        (new SpaydSerializer())->serialize(new PaymentData());
    }
}
