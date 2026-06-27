<?php

declare(strict_types=1);

namespace Vplacek\QrPayment\Serializer;

use Vplacek\QrPayment\Contract\PaymentSerializer;
use Vplacek\QrPayment\Exception\InvalidPaymentDataException;
use Vplacek\QrPayment\PaymentData;
use Vplacek\QrPayment\Support\AsciiNormalizer;

/**
 * Payment Link / Payme v2 (SBA Payment Link Standard 2.0) — slovenský standard.
 *
 * Výstup: `https://payme.sk/2/{type}/PME?IBAN=...&AM=...&CC=EUR&...`
 *
 * Povinnost polí závisí na `type`:
 *  - m, e: IBAN, AM, CC, PI, CN povinné; DT vynechat
 *  - q:    IBAN, CN povinné; zbytek volitelný
 *  - p:    IBAN, CN povinné; zbytek volitelný (DT povolen)
 */
final class PaymentLinkSerializer implements PaymentSerializer
{
    public const TYPE_POI_DYNAMIC = 'm';

    public const TYPE_ECOMMERCE = 'e';

    public const TYPE_POI_STATIC = 'q';

    public const TYPE_P2P = 'p';

    private const VALID_TYPES = [
        self::TYPE_POI_DYNAMIC,
        self::TYPE_ECOMMERCE,
        self::TYPE_POI_STATIC,
        self::TYPE_P2P,
    ];

    private const MAX_RECIPIENT_NAME = 70;

    private const MAX_MESSAGE = 140;

    private readonly string $type;

    public function __construct(
        string $type = self::TYPE_P2P,
        private readonly string $domain = 'payme.sk',
        private readonly string $schemeId = 'PME',
    ) {
        if (!in_array($type, self::VALID_TYPES, true)) {
            throw new InvalidPaymentDataException(sprintf(
                'Neplatný Payment Link type "%s" (povolené: %s).',
                $type,
                implode(', ', self::VALID_TYPES),
            ));
        }

        $this->type = $type;
    }

    public function serialize(PaymentData $payment): string
    {
        $iban = $payment->getIban();
        if ($iban === null) {
            throw new InvalidPaymentDataException('Payment Link vyžaduje IBAN.');
        }

        $name = $payment->getRecipientName();
        if ($name === null || trim($name) === '') {
            throw new InvalidPaymentDataException('Payment Link vyžaduje jméno příjemce (CN).');
        }

        if ($payment->getCurrency() !== 'EUR') {
            throw new InvalidPaymentDataException('Payment Link v2 podporuje pouze měnu EUR.');
        }

        /** @var array<string, string> $params */
        $params = [];
        $params['IBAN'] = $iban;
        $params['CN'] = $this->prepareText($name, self::MAX_RECIPIENT_NAME);

        if (($amount = $payment->getAmount()) !== null) {
            $params['AM'] = $amount->toString();
            $params['CC'] = 'EUR';
        }

        $paymentIdentification = $this->buildPaymentIdentification($payment);
        if ($paymentIdentification !== null) {
            $params['PI'] = $paymentIdentification;
        }

        if (($message = $payment->getMessage()) !== null) {
            $params['MSG'] = $this->prepareText($message, self::MAX_MESSAGE);
        }

        if (($dueDate = $payment->getDueDate()) !== null && $this->type === self::TYPE_P2P) {
            $params['DT'] = $dueDate->format('Y-m-d');
        }

        $this->assertRequiredForType($params);

        $query = http_build_query($params, '', '&', PHP_QUERY_RFC1738);

        return sprintf('https://%s/2/%s/%s?%s', $this->domain, $this->type, $this->schemeId, $query);
    }

    /**
     * Symboly → `PI=/VS{0,10}/SS{0,10}/KS{0,4}`.
     * Nesmí začínat/končit `/` ani obsahovat `//`.
     */
    private function buildPaymentIdentification(PaymentData $payment): ?string
    {
        $parts = [];
        if (($vs = $payment->getVariableSymbol()) !== null) {
            $parts[] = '/VS' . $vs;
        }
        if (($ss = $payment->getSpecificSymbol()) !== null) {
            $parts[] = '/SS' . $ss;
        }
        if (($ks = $payment->getConstantSymbol()) !== null) {
            $parts[] = '/KS' . $ks;
        }

        if ($parts === []) {
            // Volná reference, pokud nejsou symboly.
            $ref = $payment->getPaymentReference();

            return $ref !== null ? $this->prepareText($ref, 35) : null;
        }

        return implode('', $parts);
    }

    /**
     * @param array<string, string> $params
     */
    private function assertRequiredForType(array $params): void
    {
        if ($this->type === self::TYPE_POI_DYNAMIC || $this->type === self::TYPE_ECOMMERCE) {
            foreach (['IBAN', 'AM', 'CC', 'PI', 'CN'] as $required) {
                if (!isset($params[$required])) {
                    throw new InvalidPaymentDataException(sprintf(
                        'Payment Link type "%s" vyžaduje pole %s.',
                        $this->type,
                        $required,
                    ));
                }
            }
        }
    }

    private function prepareText(string $value, int $maxLength): string
    {
        $value = AsciiNormalizer::toAscii($value);

        if (mb_strlen($value) > $maxLength) {
            $value = mb_substr($value, 0, $maxLength);
        }

        return $value;
    }
}
