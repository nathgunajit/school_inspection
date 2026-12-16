<?php

namespace App\Support;

use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QRGdImagePNG;
use chillerlan\QRCode\QRCode as Generator;
use chillerlan\QRCode\QROptions;

/**
 * 28-11-2026: QR codes as PNG data URIs (chillerlan/php-qrcode, drawn with GD), for DomPDF and web pages.
 * Used on the inspection PDF for the public, view-only page (InspectionVerifyController).
 * 16-12-2026 (round 58, test report H1): null when GD is missing or drawing fails, so the PDF prints without the QR
 * instead of failing (the views already skip an empty $qr).
 */
class QrCode
{
    /** Test hook: replaces extension_loaded('gd'). */
    public static ?\Closure $gdCheck = null;

    public static function dataUri(string $text, int $scale = 5): ?string
    {
        if (! (self::$gdCheck ? (self::$gdCheck)() : extension_loaded('gd'))) {
            return null;
        }
        try {
            $options = new QROptions([
                'outputInterface' => QRGdImagePNG::class,
                'outputBase64' => true,
                'eccLevel' => EccLevel::M,
                'scale' => $scale,
                'addQuietzone' => true,
                'quietzoneSize' => 2,
            ]);

            return (new Generator($options))->render($text);
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }
}
