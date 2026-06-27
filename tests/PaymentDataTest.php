<?php

declare(strict_types=1);

namespace Vplacek\QrPayment\Tests;

use PHPUnit\Framework\TestCase;
use Vplacek\QrPayment\Exception\InvalidPaymentDataException;
use Vplacek\QrPayment\PaymentData;

final class PaymentDataTest extends TestCase
{
    public function testValidatesIbanByDefault(): void
    {
        $this->expectException(InvalidPaymentDataException::class);
        (new PaymentData())->setIban('CZ0000000000000000000000');
    }

    public function testIbanValidationCanBeDisabled(): void
    {
        $payment = (new PaymentData())
            ->setValidateIban(false)
            ->setIban('XX00 NONSENSE');

        self::assertSame('XX00NONSENSE', $payment->getIban());
    }

    public function testNormalizesIbanSpacesAndCase(): void
    {
        $payment = (new PaymentData())->setIban('cz65 0800 0000 1920 0014 5399');

        self::assertSame('CZ6508000000192000145399', $payment->getIban());
    }

    /**
     * @return iterable<string, array{string|int, string}>
     */
    public static function amountProvider(): iterable
    {
        yield 'integer cents' => [25000, '250.00'];
        yield 'string whole' => ['250', '250.00'];
        yield 'string one decimal' => ['250.5', '250.50'];
        yield 'string two decimals' => ['0.99', '0.99'];
        yield 'leading zeros' => ['007.50', '7.50'];
    }

    /**
     * @dataProvider amountProvider
     */
    public function testAmountNeverRounds(string|int $input, string $expected): void
    {
        $payment = (new PaymentData())->setAmount($input);

        self::assertNotNull($payment->getAmount());
        self::assertSame($expected, $payment->getAmount()->toString());
    }

    public function testRejectsAmountWithTooManyDecimals(): void
    {
        $this->expectException(InvalidPaymentDataException::class);
        (new PaymentData())->setAmount('10.999');
    }

    public function testRejectsNonNumericVariableSymbol(): void
    {
        $this->expectException(InvalidPaymentDataException::class);
        (new PaymentData())->setVariableSymbol('abc');
    }

    public function testRejectsTooLongConstantSymbol(): void
    {
        $this->expectException(InvalidPaymentDataException::class);
        (new PaymentData())->setConstantSymbol('12345');
    }
}
