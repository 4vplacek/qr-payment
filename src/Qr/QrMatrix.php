<?php

declare(strict_types=1);

namespace Vplacek\QrPayment\Qr;

use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

/**
 * Tenký obal nad chillerlan QR maticí — poskytuje rozměr a tmavost modulů
 * pro vlastní SVG vykreslení (rámeček, popisek, logo).
 *
 * Quiet zone (4 moduly) je součástí matice, ECC je pevně `M`.
 */
final class QrMatrix
{
    private readonly \chillerlan\QRCode\Data\QRMatrix $matrix;

    public function __construct(string $payload, int $quietZone = 4)
    {
        $options = new QROptions([
            'eccLevel'      => EccLevel::M,
            'addQuietzone'  => true,
            'quietzoneSize' => $quietZone,
        ]);

        $this->matrix = (new QRCode($options))->addByteSegment($payload)->getQRMatrix();
    }

    /**
     * Počet modulů na stranu (včetně quiet zone).
     */
    public function size(): int
    {
        return $this->matrix->size();
    }

    /**
     * True, pokud je modul [x,y] tmavý.
     */
    public function isDark(int $x, int $y): bool
    {
        return $this->matrix->check($x, $y);
    }
}
