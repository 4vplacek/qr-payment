<?php

declare(strict_types=1);

namespace Vplacek\QrPayment\Serializer;

use Vplacek\QrPayment\Contract\PaymentSerializer;
use Vplacek\QrPayment\Exception\InvalidPaymentDataException;
use Vplacek\QrPayment\PaymentData;
use Vplacek\QrPayment\Support\AsciiNormalizer;

/**
 * EPC QR / GiroCode (EPC069-12) — EU/SEPA standard.
 *
 * Výstup: pevně dané pořadí řádků, žádné escapování:
 *   BCD / 002 / 1 / SCT / {BIC} / {jméno} / {IBAN} / {EUR částka} /
 *   {purpose} / {remittance} / {info}
 *
 * Měna pouze EUR. Celkový payload max 331 bytů.
 */
final class EpcQrSerializer implements PaymentSerializer
{
    private const SERVICE_TAG = 'BCD';

    private const VERSION = '002';

    private const CHARSET_UTF8 = '1';

    private const IDENTIFICATION = 'SCT';

    private const MAX_NAME = 70;

    private const MAX_REMITTANCE_STRUCTURED = 35;

    private const MAX_REMITTANCE_UNSTRUCTURED = 140;

    private const MAX_PURPOSE = 4;

    private const MAX_PAYLOAD_BYTES = 331;

    public function serialize(PaymentData $payment): string
    {
        $iban = $payment->getIban();
        if ($iban === null) {
            throw new InvalidPaymentDataException('EPC QR vyžaduje IBAN.');
        }

        $name = $payment->getRecipientName();
        if ($name === null || trim($name) === '') {
            throw new InvalidPaymentDataException('EPC QR vyžaduje jméno příjemce.');
        }

        if ($payment->getCurrency() !== 'EUR') {
            throw new InvalidPaymentDataException('EPC QR (SCT) podporuje pouze měnu EUR.');
        }

        $amount = $payment->getAmount();

        // Remittance je JEDEN řádek: strukturovaná reference (RF) má přednost
        // před nestrukturovanou zprávou.
        $reference = $payment->getPaymentReference();
        $message = $payment->getMessage();

        $remittance = '';
        if ($reference !== null && trim($reference) !== '') {
            $remittance = $this->prepare($reference, self::MAX_REMITTANCE_STRUCTURED);
        } elseif ($message !== null) {
            $remittance = $this->prepare($message, self::MAX_REMITTANCE_UNSTRUCTURED);
        }

        $purpose = $payment->getPurpose();

        $lines = [
            self::SERVICE_TAG,                                                  // 1
            self::VERSION,                                                     // 2
            self::CHARSET_UTF8,                                                // 3
            self::IDENTIFICATION,                                             // 4
            $payment->getBic() ?? '',                                        // 5  BIC (volitelné ve v002)
            $this->prepare($name, self::MAX_NAME),                          // 6  jméno
            $iban,                                                         // 7  IBAN
            $amount !== null ? 'EUR' . $amount->toString() : '',         // 8  částka
            $purpose !== null ? $this->prepare($purpose, self::MAX_PURPOSE) : '', // 9  purpose
            $remittance,                                                // 10 remittance (ref NEBO text)
            '',                                                        // 11 beneficiary-to-originator info
        ];

        // Odřízni prázdné trailing řádky (volitelná pole na konci).
        while ($lines !== [] && end($lines) === '') {
            array_pop($lines);
        }

        $payload = implode("\n", $lines);

        if (strlen($payload) > self::MAX_PAYLOAD_BYTES) {
            throw new InvalidPaymentDataException(sprintf(
                'EPC QR payload má %d bytů, povolené maximum je %d.',
                strlen($payload),
                self::MAX_PAYLOAD_BYTES,
            ));
        }

        return $payload;
    }

    private function prepare(string $value, int $maxLength): string
    {
        $value = AsciiNormalizer::toAscii($value);

        if (mb_strlen($value) > $maxLength) {
            $value = mb_substr($value, 0, $maxLength);
        }

        return $value;
    }
}
