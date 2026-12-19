<?php

namespace App\Services\Certificates;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use BaconQrCode\Renderer\Color\Rgb;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\Fill;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use InvalidArgumentException;

/** Vector QR (pure PHP, no extension). Error-correction level Q; quiet zone is part of the SVG. */
final class CertificateQr
{
    public static function svg(string $text, string $dark = '#000000'): string
    {
        if ($text === '' || strlen($text) > 500 || preg_match('/[^\x20-\x7E]/', $text) === 1) {
            throw new InvalidArgumentException('QR payload must be 1-500 printable ASCII characters.');
        }

        [$r, $g, $b] = sscanf(ltrim($dark, '#'), '%02x%02x%02x');
        $style = new RendererStyle(240, 2, null, null, Fill::uniformColor(new Rgb(255, 255, 255), new Rgb($r, $g, $b)));

        return (new Writer(new ImageRenderer($style, new SvgImageBackEnd)))
            ->writeString($text, Encoder::DEFAULT_BYTE_MODE_ENCODING, ErrorCorrectionLevel::Q());
    }
}
