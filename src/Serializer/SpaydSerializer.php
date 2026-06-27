<?php

declare(strict_types=1);

namespace Vplacek\QrPayment\Serializer;

use Vplacek\QrPayment\Contract\PaymentSerializer;
use Vplacek\QrPayment\Exception\InvalidPaymentDataException;
use Vplacek\QrPayment\PaymentData;
use Vplacek\QrPayment\Support\AsciiNormalizer;

/**
 * SPAYD (Short Payment Descriptor) — český standard ČBA.
 *
 * Výstup: `SPD*1.0*ACC:...*AM:...*CC:...*...`
 *
 * Opravy oproti staré knihovně:
 *  - escapování `*` → `%2A` v hodnotách,
 *  - ořez zprava → ořez **zleva** (spec: „truncated from the left"),
 *  - uppercase hodnot kvůli alphanumeric QR módu,
 *  - ASCII normalizace jmen/zpráv.
 */
final class SpaydSerializer implements PaymentSerializer
{
    private const MAX_RECIPIENT_NAME = 35;

    private const MAX_MESSAGE = 60;

    public function __construct(
        private readonly bool $withCrc32 = false,
    ) {
    }

    public function serialize(PaymentData $payment): string
    {
        $iban = $payment->getIban();
        if ($iban === null) {
            throw new InvalidPaymentDataException('SPAYD vyžaduje IBAN (ACC).');
        }

        /** @var array<string, string> $fields */
        $fields = [];

        $bic = $payment->getBic();
        $fields['ACC'] = $bic !== null ? $iban . '+' . $bic : $iban;

        $amount = $payment->getAmount();
        if ($amount !== null) {
            $fields['AM'] = $amount->toString();
        }

        $fields['CC'] = $payment->getCurrency();

        if (($name = $payment->getRecipientName()) !== null) {
            $fields['RN'] = $this->prepareText($name, self::MAX_RECIPIENT_NAME);
        }

        if (($vs = $payment->getVariableSymbol()) !== null) {
            $fields['X-VS'] = $vs;
        }

        if (($ss = $payment->getSpecificSymbol()) !== null) {
            $fields['X-SS'] = $ss;
        }

        if (($ks = $payment->getConstantSymbol()) !== null) {
            $fields['X-KS'] = $ks;
        }

        if (($ref = $payment->getPaymentReference()) !== null) {
            $fields['RF'] = $this->prepareText($ref, 16);
        }

        if (($type = $payment->getEffectivePaymentType()) !== null) {
            $fields['PT'] = $this->prepareValue($type);
        }

        if (($message = $payment->getMessage()) !== null) {
            $fields['MSG'] = $this->prepareText($message, self::MAX_MESSAGE);
        }

        if (($dueDate = $payment->getDueDate()) !== null) {
            $fields['DT'] = $dueDate->format('Ymd');
        }

        // Kanonické pořadí kvůli stabilitě a (volitelnému) CRC32.
        ksort($fields);

        if ($this->withCrc32) {
            $fields['CRC32'] = $this->crc32($fields);
        }

        $segments = ['SPD', '1.0'];
        foreach ($fields as $key => $value) {
            $segments[] = $key . ':' . $value;
        }

        return implode('*', $segments);
    }

    /**
     * Normalizace na ASCII, uppercase, ořez zleva na maxLength a escapování.
     */
    private function prepareText(string $value, int $maxLength): string
    {
        $value = AsciiNormalizer::toAscii($value);
        $value = $this->prepareValue($value);

        // Ořez ZLEVA dle SPAYD specifikace.
        if (mb_strlen($value) > $maxLength) {
            $value = mb_substr($value, -$maxLength);
        }

        return $value;
    }

    /**
     * Uppercase (alphanumeric QR mód) + escapování `*` a `%`.
     */
    private function prepareValue(string $value): string
    {
        // `%` musí být escapováno první, aby se nepoškodily vzniklé escape sekvence.
        $value = str_replace('%', '%25', $value);
        $value = str_replace('*', '%2A', $value);

        return strtoupper($value);
    }

    /**
     * CRC32 (IEEE 802.3) přes kanonický payload, HEX uppercase.
     *
     * @param array<string, string> $fields
     */
    private function crc32(array $fields): string
    {
        $segments = ['SPD', '1.0'];
        foreach ($fields as $key => $value) {
            $segments[] = $key . ':' . $value;
        }

        return strtoupper(str_pad(dechex(crc32(implode('*', $segments))), 8, '0', STR_PAD_LEFT));
    }
}
