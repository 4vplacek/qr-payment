<?php

declare(strict_types=1);

namespace Vplacek\QrPayment\Support;

/**
 * Validace IBAN: formát + mod-97 checksum dle ISO 13616 / ISO 7064.
 */
final class IbanValidator
{
    /**
     * Vrátí true, pokud je IBAN strukturálně platný a sedí mod-97 checksum.
     * Vstup je posuzován case-insensitive a bez mezer.
     */
    public static function isValid(string $iban): bool
    {
        $normalized = self::normalize($iban);

        if (preg_match('/^[A-Z]{2}[0-9]{2}[A-Z0-9]{1,30}$/', $normalized) !== 1) {
            return false;
        }

        return self::mod97($normalized) === 1;
    }

    /**
     * Odstraní mezery a převede na uppercase.
     */
    public static function normalize(string $iban): string
    {
        return strtoupper((string) preg_replace('/\s+/', '', $iban));
    }

    /**
     * mod-97 dle ISO 7064: přesun prvních 4 znaků na konec, písmena → čísla
     * (A=10 … Z=35), zbytek po dělení 97.
     */
    private static function mod97(string $iban): int
    {
        $rearranged = substr($iban, 4) . substr($iban, 0, 4);

        $numeric = '';
        foreach (str_split($rearranged) as $char) {
            $numeric .= ctype_alpha($char)
                ? (string) (ord($char) - 55) // A=10 … Z=35
                : $char;
        }

        // Postupné modulo kvůli velkým číslům bez bcmath/gmp.
        $remainder = 0;
        foreach (str_split($numeric) as $digit) {
            $remainder = ($remainder * 10 + (int) $digit) % 97;
        }

        return $remainder;
    }
}
