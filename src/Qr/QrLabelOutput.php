<?php

declare(strict_types=1);

namespace Vplacek\QrPayment\Qr;

use Vplacek\QrPayment\Exception\UnsupportedFormatException;

/**
 * Vykreslí QR (PNG) s textovým popiskem pod kódem — např. „QR Platba" (CZ),
 * „Payme" (SK), „GiroCode" (EU) nebo vlastní.
 *
 * Defaultně používá vestavěný GD bitmapový font (žádný přibalený proprietární
 * font → nulové licenční riziko). Volitelně lze předat cestu k TTF fontu
 * (doporučeno svobodné DejaVu Sans / Liberation Sans).
 */
final class QrLabelOutput
{
    public function __construct(
        private readonly QrRenderer $renderer,
        private readonly string $label = 'QR Platba',
        private readonly ?string $ttfFontPath = null,
        private readonly int $fontSize = 16,
    ) {
    }

    /**
     * Binární PNG s QR kódem a popiskem dole.
     */
    public function png(): string
    {
        $qr = @imagecreatefromstring($this->renderer->png());
        if ($qr === false) {
            throw new UnsupportedFormatException('Nepodařilo se načíst vyrenderovaný QR PNG.');
        }

        $qrWidth = imagesx($qr);
        $qrHeight = imagesy($qr);

        [$labelWidth, $labelHeight] = $this->measureLabel();
        $padding = 10;
        $canvasWidth = max($qrWidth, $labelWidth + 2 * $padding);
        $canvasHeight = $qrHeight + $labelHeight + $padding;

        $canvas = imagecreatetruecolor($canvasWidth, $canvasHeight);
        $white = (int) imagecolorallocate($canvas, 255, 255, 255);
        $black = (int) imagecolorallocate($canvas, 0, 0, 0);
        imagefilledrectangle($canvas, 0, 0, $canvasWidth, $canvasHeight, $white);

        // QR vycentrovat vodorovně.
        imagecopy($canvas, $qr, intdiv($canvasWidth - $qrWidth, 2), 0, 0, 0, $qrWidth, $qrHeight);

        $this->drawLabel($canvas, $black, $canvasWidth, $qrHeight, $labelWidth, $labelHeight);

        ob_start();
        imagepng($canvas);
        $data = (string) ob_get_clean();

        return $data;
    }

    public function pngDataUri(): string
    {
        return 'data:image/png;base64,' . base64_encode($this->png());
    }

    /**
     * @return array{int, int} šířka a výška popisku v pixelech
     */
    private function measureLabel(): array
    {
        if ($this->ttfFontPath !== null) {
            $box = imagettfbbox($this->fontSize, 0, $this->ttfFontPath, $this->label);
            if ($box === false) {
                throw new UnsupportedFormatException('Neplatný TTF font: ' . $this->ttfFontPath);
            }
            $width = abs($box[2] - $box[0]);
            $height = abs($box[7] - $box[1]);

            return [$width, $height + 8];
        }

        // Vestavěný GD font 5: ~9 px na znak, 15 px výška.
        return [imagefontwidth(5) * strlen($this->label), imagefontheight(5) + 8];
    }

    private function drawLabel(
        \GdImage $canvas,
        int $color,
        int $canvasWidth,
        int $qrHeight,
        int $labelWidth,
        int $labelHeight,
    ): void {
        $x = intdiv($canvasWidth - $labelWidth, 2);

        if ($this->ttfFontPath !== null) {
            imagettftext($canvas, $this->fontSize, 0, $x, $qrHeight + $labelHeight - 4, $color, $this->ttfFontPath, $this->label);

            return;
        }

        imagestring($canvas, 5, $x, $qrHeight + 2, $this->label, $color);
    }
}
