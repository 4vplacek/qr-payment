<?php

declare(strict_types=1);

namespace Vplacek\QrPayment\Tests;

use PHPUnit\Framework\TestCase;
use Vplacek\QrPayment\Exception\InvalidPaymentDataException;
use Vplacek\QrPayment\PaymentData;
use Vplacek\QrPayment\Serializer\PaymentLinkSerializer;

final class PaymentLinkSerializerTest extends TestCase
{
    private function eurPayment(): PaymentData
    {
        return (new PaymentData())
            ->setIban('SK3112000000198742637541')
            ->setAmount('99.90')
            ->setCurrency('EUR')
            ->setVariableSymbol('1234567890')
            ->setConstantSymbol('0308')
            ->setRecipientName('Janko Hraško');
    }

    public function testProducesP2pLink(): void
    {
        $result = (new PaymentLinkSerializer())->serialize($this->eurPayment());

        self::assertStringStartsWith('https://payme.sk/2/p/PME?', $result);
        self::assertStringContainsString('IBAN=SK3112000000198742637541', $result);
        self::assertStringContainsString('AM=99.90', $result);
        self::assertStringContainsString('CC=EUR', $result);
        self::assertStringContainsString('CN=Janko+Hrasko', $result);
    }

    public function testBuildsPaymentIdentificationFromSymbols(): void
    {
        $result = (new PaymentLinkSerializer())->serialize($this->eurPayment());

        // PI=/VS1234567890/KS0308 (URL-encoded slashes)
        self::assertStringContainsString('PI=%2FVS1234567890%2FKS0308', $result);
    }

    public function testRejectsNonEurCurrency(): void
    {
        $payment = (new PaymentData())
            ->setIban('SK3112000000198742637541')
            ->setCurrency('CZK')
            ->setRecipientName('Test');

        $this->expectException(InvalidPaymentDataException::class);
        (new PaymentLinkSerializer())->serialize($payment);
    }

    public function testRequiresRecipientName(): void
    {
        $payment = (new PaymentData())
            ->setIban('SK3112000000198742637541')
            ->setCurrency('EUR');

        $this->expectException(InvalidPaymentDataException::class);
        (new PaymentLinkSerializer())->serialize($payment);
    }

    public function testEcommerceTypeRequiresAmount(): void
    {
        $payment = (new PaymentData())
            ->setIban('SK3112000000198742637541')
            ->setCurrency('EUR')
            ->setRecipientName('Shop')
            ->setVariableSymbol('1');

        $this->expectException(InvalidPaymentDataException::class);
        (new PaymentLinkSerializer(PaymentLinkSerializer::TYPE_ECOMMERCE))->serialize($payment);
    }

    public function testRejectsInvalidType(): void
    {
        $this->expectException(InvalidPaymentDataException::class);
        new PaymentLinkSerializer('x');
    }

    public function testConfigurableDomain(): void
    {
        $result = (new PaymentLinkSerializer(domain: 'example.com'))->serialize($this->eurPayment());

        self::assertStringStartsWith('https://example.com/2/p/PME?', $result);
    }
}
