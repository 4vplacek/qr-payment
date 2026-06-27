<?php

declare(strict_types=1);

namespace Vplacek\QrPayment\Qr;

use Vplacek\QrPayment\Exception\UnsupportedFormatException;

/**
 * Brandovaný SVG výstup QR kódu — kreslí matici modulů vlastním SVG a přidává
 * volitelný rámeček, textový popisek nebo vložené logo pod kódem.
 *
 * Připravené presety:
 *  - {@see qrPlatba()}: rámeček (tenká černá čára kolem quiet zone) + nápis
 *    „QR platba" (oficiální branding ČBA, Arial Bold).
 *  - {@see payme()}: vložené Payme logo (SVG) pod QR kódem.
 *  - {@see plain()}: holý QR bez brandingu (vhodné pro EPC / GiroCode).
 */
final class BrandedSvgOutput
{
    private const PAYME_LOGO_PATH = __DIR__ . '/../../resources/payme-logo.svg';

    /** Velikost jednoho modulu (T) v SVG jednotkách. */
    private const MODULE = 10;

    /** Quiet zone v modulech (musí sedět s {@see QrMatrix}). */
    private const QUIET_ZONE = 4;

    private function __construct(
        private readonly QrMatrix $matrix,
        private readonly bool $border,
        private readonly ?string $textLabel,
        private readonly ?string $logoSvgPath,
        private readonly string $logoFill,
    ) {
    }

    /**
     * CZ — oficiální „QR platba" branding: rámeček + textový popisek.
     */
    public static function qrPlatba(string $payload, string $label = 'QR platba'): self
    {
        return new self(new QrMatrix($payload, self::QUIET_ZONE), true, $label, null, '#000000');
    }

    /**
     * SK — QR s vloženým Payme logem.
     */
    public static function payme(string $payload, string $logoFill = '#2d2d2d'): self
    {
        return new self(new QrMatrix($payload, self::QUIET_ZONE), false, null, self::PAYME_LOGO_PATH, $logoFill);
    }

    /**
     * Holý QR bez brandingu (EPC / GiroCode nepotřebuje žádné).
     */
    public static function plain(string $payload): self
    {
        return new self(new QrMatrix($payload, self::QUIET_ZONE), false, null, null, '#000000');
    }

    public function svg(): string
    {
        $size = $this->matrix->size();
        $qrPx = $size * self::MODULE;

        $footerHeight = $this->footerHeight();
        $totalHeight = $qrPx + $footerHeight;

        $parts = [];
        $parts[] = sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %d %d" width="%d" height="%d">',
            $qrPx,
            $totalHeight,
            $qrPx,
            $totalHeight,
        );
        $parts[] = sprintf('<rect width="%d" height="%d" fill="#ffffff"/>', $qrPx, $totalHeight);
        $parts[] = $this->modulesPath();

        if ($this->border) {
            $parts[] = $this->borderRect($qrPx);
        }

        if ($this->textLabel !== null) {
            $parts[] = $this->labelText($qrPx);
        }

        if ($this->logoSvgPath !== null) {
            $parts[] = $this->logoElement($qrPx);
        }

        $parts[] = '</svg>';

        return implode('', $parts);
    }

    public function svgDataUri(): string
    {
        return 'data:image/svg+xml;base64,' . base64_encode($this->svg());
    }

    private function footerHeight(): int
    {
        if ($this->textLabel !== null) {
            // 4T výška textu + 2T mezera (spec QR Platba: text 16T x 4T pod rámečkem).
            return 6 * self::MODULE;
        }

        if ($this->logoSvgPath !== null) {
            // Logo výšky 5T + 2T mezera.
            return 7 * self::MODULE;
        }

        return 0;
    }

    /**
     * Všechny tmavé moduly jako jeden <path> (efektivní).
     */
    private function modulesPath(): string
    {
        $size = $this->matrix->size();
        $m = self::MODULE;

        $d = '';
        for ($y = 0; $y < $size; $y++) {
            for ($x = 0; $x < $size; $x++) {
                if ($this->matrix->isDark($x, $y)) {
                    $d .= sprintf('M%d %dh%dv%dh-%dz', $x * $m, $y * $m, $m, $m, $m);
                }
            }
        }

        return sprintf('<path d="%s" fill="#000000"/>', $d);
    }

    private function borderRect(int $qrPx): string
    {
        // Tenká černá čára kolem vnější hrany quiet zone (spec: 1,5pt).
        $stroke = max(1, (int) round(self::MODULE * 0.15));
        $half = $stroke / 2;

        return sprintf(
            '<rect x="%s" y="%s" width="%s" height="%s" fill="none" stroke="#000000" stroke-width="%d"/>',
            $half,
            $half,
            $qrPx - $stroke,
            $qrPx - $stroke,
            $stroke,
        );
    }

    private function labelText(int $qrPx): string
    {
        $m = self::MODULE;
        // Horizontálně zarovnáno na hranu QR kódu (za quiet zone), vertikálně pod rámeček.
        $x = self::QUIET_ZONE * $m;
        $fontSize = (int) round(3.4 * $m);
        $baseline = $qrPx + 2 * $m + $fontSize;

        return sprintf(
            '<text x="%d" y="%d" font-family="Arial, Helvetica, sans-serif" font-weight="bold" font-size="%d" fill="#000000">%s</text>',
            $x,
            $baseline,
            $fontSize,
            htmlspecialchars($this->textLabel ?? '', ENT_QUOTES | ENT_XML1),
        );
    }

    private function logoElement(int $qrPx): string
    {
        if ($this->logoSvgPath === null || !is_file($this->logoSvgPath)) {
            throw new UnsupportedFormatException('Logo SVG nenalezeno: ' . (string) $this->logoSvgPath);
        }

        $raw = (string) file_get_contents($this->logoSvgPath);

        if (preg_match('/viewBox="([^"]+)"/', $raw, $vb) !== 1) {
            throw new UnsupportedFormatException('Logo SVG nemá viewBox.');
        }
        $viewBox = $vb[1];
        [, , $vbW, $vbH] = array_map('floatval', preg_split('/[\s,]+/', $viewBox) ?: []);

        // Vnitřek <svg>…</svg> s aplikovanou barvou.
        if (preg_match('/<svg[^>]*>(.*)<\/svg>/s', $raw, $inner) !== 1) {
            throw new UnsupportedFormatException('Logo SVG má neočekávanou strukturu.');
        }
        $content = str_ireplace(['#ffffff', '#FFF', 'white'], $this->logoFill, $inner[1]);

        $m = self::MODULE;
        $logoHeight = 5 * $m;
        $logoWidth = $vbH > 0 ? $logoHeight * ($vbW / $vbH) : $logoHeight;
        $x = ($qrPx - $logoWidth) / 2; // vycentrovat
        $y = $qrPx + 2 * $m;

        return sprintf(
            '<svg x="%s" y="%d" width="%s" height="%d" viewBox="%s" preserveAspectRatio="xMidYMid meet">%s</svg>',
            round($x, 2),
            $y,
            round($logoWidth, 2),
            $logoHeight,
            htmlspecialchars($viewBox, ENT_QUOTES | ENT_XML1),
            $content,
        );
    }
}
