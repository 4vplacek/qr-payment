<?php

declare(strict_types=1);

namespace Vplacek\QrPayment\Tests;

use PHPUnit\Framework\TestCase;
use Vplacek\QrPayment\Exception\InvalidPaymentDataException;
use Vplacek\QrPayment\PaymentData;
use Vplacek\QrPayment\Serializer\EpcQrSerializer;

final class EpcQrSerializerTest extends TestCase
{
    public function testProducesCanonicalEpcPayload(): void
    {
        $payment = (new PaymentData())
            ->setIban('DE71110220330123456789')
            ->setBic('BHBLDEHHXXX')
            ->setAmount('12.50')
            ->setCurrency('EUR')
            ->setRecipientName('Franz Mustermänn')
            ->setMessage('Rechnung 123');

        $result = (new EpcQrSerializer())->serialize($payment);

        $expected = implode("\n", [
            'BCD',
            '002',
            '1',
            'SCT',
            'BHBLDEHHXXX',
            'Franz Mustermann',
            'DE71110220330123456789',
            'EUR12.50',
            '',
            'Rechnung 123',
        ]);

        self::assertSame($expected, $result);
    }

    public function testStructuredReferenceTakesPrecedence(): void
    {
        $payment = (new PaymentData())
            ->setIban('DE71110220330123456789')
            ->setCurrency('EUR')
            ->setRecipientName('Test')
            ->setPaymentReference('RF18539007547034')
            ->setMessage('ignored');

        $result = (new EpcQrSerializer())->serialize($payment);
        $lines = explode("\n", $result);

        self::assertSame('RF18539007547034', $lines[9]);
    }

    public function testRejectsNonEur(): void
    {
        $payment = (new PaymentData())
            ->setIban('DE71110220330123456789')
            ->setCurrency('CZK')
            ->setRecipientName('Test');

        $this->expectException(InvalidPaymentDataException::class);
        (new EpcQrSerializer())->serialize($payment);
    }

    public function testEnforces331ByteLimit(): void
    {
        $payment = (new PaymentData())
            ->setIban('DE71110220330123456789')
            ->setCurrency('EUR')
            ->setRecipientName(str_repeat('A', 70))
            ->setMessage(str_repeat('B', 140));

        // 140 znaků zprávy + 70 jméno + zbytek je pod limitem; ověř, že projde.
        $result = (new EpcQrSerializer())->serialize($payment);
        self::assertLessThanOrEqual(331, strlen($result));
    }
}
