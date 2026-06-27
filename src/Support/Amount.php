<?php

declare(strict_types=1);

namespace Vplacek\QrPayment\Support;

use Vplacek\QrPayment\Exception\InvalidPaymentDataException;

/**
 * Peněžní částka bez jakéhokoli zaokrouhlování.
 *
 * Vstup je buď dekadický string (`'250'`, `'250.5'`, `'250.00'`), nebo int
 * v minoritních jednotkách (centy/haléře, `25000` = 250.00). Float se
 * vědomě nepřijímá — vylučuje chyby reprezentace a tiché zaokrouhlení.
 *
 * @immutable
 */
final class Amount
{
    /** Celá část (bez znaménka). */
    private readonly string $integerPart;

    /** Setinná část, vždy přesně 2 číslice. */
    private readonly string $fractionPart;

    private function __construct(string $integerPart, string $fractionPart)
    {
        $this->integerPart = $integerPart;
        $this->fractionPart = $fractionPart;
    }

    /**
     * @param string|int $value dekadický string nebo int v minoritních jednotkách
     *
     * @throws InvalidPaymentDataException
     */
    public static function from(string|int $value): self
    {
        if (is_int($value)) {
            return self::fromMinorUnits($value);
        }

        $trimmed = trim($value);

        if (preg_match('/^\d+(\.\d{1,2})?$/', $trimmed) !== 1) {
            throw new InvalidPaymentDataException(sprintf(
                'Neplatná částka "%s": povolen je nezáporný dekadický řetězec s max. 2 desetinnými místy (např. "250.00"), nebo int v centech.',
                $value,
            ));
        }

        [$integer, $fraction] = array_pad(explode('.', $trimmed, 2), 2, '');
        $integer = ltrim($integer, '0');
        if ($integer === '') {
            $integer = '0';
        }

        return new self($integer, str_pad($fraction, 2, '0'));
    }

    private static function fromMinorUnits(int $minor): self
    {
        if ($minor < 0) {
            throw new InvalidPaymentDataException('Částka v minoritních jednotkách nesmí být záporná.');
        }

        $integer = intdiv($minor, 100);
        $fraction = $minor % 100;

        return new self((string) $integer, str_pad((string) $fraction, 2, '0', STR_PAD_LEFT));
    }

    /**
     * Formát se 2 desetinnými místy (`250.00`) — pro SPAYD/Payment Link/EPC.
     */
    public function toString(): string
    {
        return $this->integerPart . '.' . $this->fractionPart;
    }

    public function __toString(): string
    {
        return $this->toString();
    }
}
