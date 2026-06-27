<?php

declare(strict_types=1);

namespace Vplacek\QrPayment\Support;

/**
 * Odstranění diakritiky / transliterace do ASCII.
 *
 * Primárně přes intl transliterator (`Any-Latin; Latin-ASCII`), s fallbackem
 * na iconv `//TRANSLIT`. Řeší CZ/SK znaky (ě š č ř ž ý á í é ů ô ľ ŕ …).
 */
final class AsciiNormalizer
{
    private static ?\Transliterator $transliterator = null;

    /**
     * Vrátí ASCII variantu řetězce (bez diakritiky). Znaky, které nelze
     * přepsat, jsou odstraněny.
     */
    public static function toAscii(string $value): string
    {
        if ($value === '') {
            return '';
        }

        $result = self::viaIntl($value);

        if ($result === null) {
            $result = self::viaIconv($value);
        }

        // Odstraň zbylé ne-ASCII znaky, které transliterace nezvládla.
        return (string) preg_replace('/[^\x20-\x7E]/', '', $result);
    }

    private static function viaIntl(string $value): ?string
    {
        if (!class_exists(\Transliterator::class)) {
            return null;
        }

        if (self::$transliterator === null) {
            $instance = \Transliterator::create('Any-Latin; Latin-ASCII; [-翿] remove');
            if ($instance === null) {
                return null;
            }
            self::$transliterator = $instance;
        }

        $result = self::$transliterator->transliterate($value);

        return $result === false ? null : $result;
    }

    private static function viaIconv(string $value): string
    {
        $result = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);

        return $result === false ? $value : $result;
    }
}
