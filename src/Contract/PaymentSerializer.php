<?php

declare(strict_types=1);

namespace Vplacek\QrPayment\Contract;

use Vplacek\QrPayment\PaymentData;

/**
 * Serializer převádí sdílený {@see PaymentData} na textový payload
 * konkrétního platebního standardu (SPAYD / Payment Link / EPC QR).
 */
interface PaymentSerializer
{
    /**
     * @throws \Vplacek\QrPayment\Exception\InvalidPaymentDataException
     */
    public function serialize(PaymentData $payment): string;
}
