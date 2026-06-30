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

        if ($this->textLabel !== null) {
            // Rámeček se spodní hranou přerušenou popiskem (oficiální „QR platba").
            $parts[] = $this->frameWithLabel($qrPx);
        } elseif ($this->border) {
            $parts[] = $this->borderRect($qrPx);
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
            // Pruh mezi QR a spodní hranou (2T) + spodní polovina textu + okraj.
            return $this->labelBand() + (int) ceil($this->labelFontSize() / 2) + self::MODULE;
        }

        if ($this->logoSvgPath !== null) {
            // Logo výšky 5T + 2T mezera.
            return 7 * self::MODULE;
        }

        return 0;
    }

    /** Bílý pruh mezi spodní hranou QR a spodní čarou rámečku. */
    private function labelBand(): int
    {
        return 2 * self::MODULE;
    }

    private function labelFontSize(): int
    {
        return (int) round(3.4 * self::MODULE);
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

    /**
     * Rámeček kolem QR, jehož spodní hrana je přerušena vystředěným popiskem
     * „QR platba" — text leží na čáře a po obou stranách čára pokračuje.
     */
    private function frameWithLabel(int $qrPx): string
    {
        $stroke = max(1, (int) round(self::MODULE * 0.15));
        $half = $stroke / 2;

        $left = $half;
        $right = $qrPx - $half;
        $top = $half;
        $bottomY = $qrPx + $this->labelBand();

        $fontSize = $this->labelFontSize();
        $label = htmlspecialchars($this->textLabel ?? '', ENT_QUOTES | ENT_XML1);

        // Odhad šířky textu (Arial Bold ~0,62em na znak) + odsazení čáry od textu.
        $approxWidth = mb_strlen($this->textLabel ?? '') * $fontSize * 0.62;
        $pad = self::MODULE;
        // Text zarovnán na levou hranu QR kódu (těsně za quiet zone).
        $textX = self::QUIET_ZONE * self::MODULE;
        $gapStart = $textX - $pad;
        $gapEnd = $textX + $approxWidth + $pad;

        // Obrys: horní + pravá + spodní (vpravo od textu) … mezera … spodní (vlevo) + levá.
        $d = sprintf(
            'M%s %s H%s V%s H%s M%s %s H%s V%s',
            $this->n($left),
            $this->n($top),
            $this->n($right),
            $this->n($bottomY),
            $this->n($gapEnd),
            $this->n($gapStart),
            $this->n($bottomY),
            $this->n($left),
            $this->n($top),
        );

        return sprintf(
            '<path d="%s" fill="none" stroke="#000000" stroke-width="%d"/>'
            . '<text x="%s" y="%s" text-anchor="start" dominant-baseline="middle"'
            . ' font-family="Arial, Helvetica, sans-serif" font-weight="bold" font-size="%d" fill="#000000">%s</text>',
            $d,
            $stroke,
            $this->n($textX),
            $this->n($bottomY),
            $fontSize,
            $label,
        );
    }

    /** Formátování souřadnice (celé číslo bez desetinné tečky, jinak 2 místa). */
    private function n(float|int $value): string
    {
        return $value == (int) $value ? (string) (int) $value : (string) round($value, 2);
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
