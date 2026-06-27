<?php

declare(strict_types=1);

namespace Vplacek\QrPayment\Exception;

use RuntimeException;

/**
 * Vyhozena, pokud je požadován formát/výstup, který není podporován
 * (např. PNG bez ext-gd, neznámý Payment Link type).
 */
final class UnsupportedFormatException extends RuntimeException
{
}
