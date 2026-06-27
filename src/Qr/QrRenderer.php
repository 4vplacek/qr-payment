<?php

declare(strict_types=1);

namespace Vplacek\QrPayment\Qr;

use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QROutputInterface;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Vplacek\QrPayment\Exception\UnsupportedFormatException;
use Vplacek\QrPayment\PaymentData;
use Vplacek\QrPayment\Serializer\EpcQrSerializer;
use Vplacek\QrPayment\Serializer\PaymentLinkSerializer;
use Vplacek\QrPayment\Serializer\SpaydSerializer;

/**
 * Formát-agnostický renderer QR kódu nad chillerlan/php-qrcode.
 *
 * Bere hotový **string** z libovolného serializeru a renderuje PNG / SVG.
 * Error correction je pevně `M` (15 %) dle specifikací všech tří formátů.
 *
 * Tovární metody {@see fromSpayd()} / {@see fromPaymentLink()} / {@see fromEpc()}
 * jsou jen tenké wrappery — zavolají serializer a předají výsledný string.
 */
final class QrRenderer
{
    public function __construct(
        private readonly string $payload,
        private readonly int $scale = 10,
    ) {
    }

    public static function fromString(string $payload, int $scale = 10): self
    {
        return new self($payload, $scale);
    }

    public static function fromSpayd(PaymentData $payment, ?SpaydSerializer $serializer = null, int $scale = 10): self
    {
        return new self(($serializer ?? new SpaydSerializer())->serialize($payment), $scale);
    }

    public static function fromPaymentLink(PaymentData $payment, ?PaymentLinkSerializer $serializer = null, int $scale = 10): self
    {
        return new self(($serializer ?? new PaymentLinkSerializer())->serialize($payment), $scale);
    }

    public static function fromEpc(PaymentData $payment, ?EpcQrSerializer $serializer = null, int $scale = 10): self
    {
        return new self(($serializer ?? new EpcQrSerializer())->serialize($payment), $scale);
    }

    /**
     * Binární PNG data.
     */
    public function png(): string
    {
        return $this->render(QROutputInterface::GDIMAGE_PNG, false);
    }

    /**
     * SVG jako string.
     */
    public function svg(): string
    {
        return $this->render(QROutputInterface::MARKUP_SVG, false);
    }

    /**
     * `data:image/png;base64,...` — vhodné do `<img src>`.
     */
    public function pngDataUri(): string
    {
        return $this->render(QROutputInterface::GDIMAGE_PNG, true);
    }

    /**
     * `data:image/svg+xml;base64,...`.
     */
    public function svgDataUri(): string
    {
        return $this->render(QROutputInterface::MARKUP_SVG, true);
    }

    /**
     * Surový payload, který se do QR zakóduje.
     */
    public function getPayload(): string
    {
        return $this->payload;
    }

    private function render(string $outputType, bool $base64): string
    {
        $options = new QROptions([
            'outputType'       => $outputType,
            'eccLevel'         => EccLevel::M,
            'scale'            => $this->scale,
            'outputBase64'     => $base64,
            'imageBase64'      => $base64,
            'drawLightModules' => true,
        ]);

        $result = (new QRCode($options))->render($this->payload);

        // QRCode::render() je typovaný jako mixed; pro naše outputy je to vždy string.
        if (!is_string($result)) {
            throw new UnsupportedFormatException('Renderer vrátil neočekávaný typ výstupu.');
        }

        return $result;
    }
}
