<?php

declare(strict_types=1);

namespace Vplacek\QrPayment\Exception;

use InvalidArgumentException;

/**
 * Vyhozena při neplatných vstupních datech platby (chybějící povinné pole,
 * nevalidní IBAN, nepovolená měna, špatný formát částky apod.).
 */
final class InvalidPaymentDataException extends InvalidArgumentException
{
}
