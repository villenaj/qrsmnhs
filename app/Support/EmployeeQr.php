<?php

namespace App\Support;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/**
 * The text inside an employee's QR code: "SMNHS1:<employee id>:<signature>".
 *
 * The signature stops someone from making a working QR code just by knowing an
 * employee ID number. It is tied to QR_SECRET (or APP_KEY), so changing that
 * secret means reprinting every QR card.
 */
class EmployeeQr
{
    private const PREFIX = 'SMNHS1';

    public static function payload($employeeId): string
    {
        $base = self::PREFIX . ':' . $employeeId;
        return $base . ':' . self::sign($base);
    }

    /**
     * The employee's QR code as an inline SVG image.
     */
    public static function svg($employeeId, int $size = 220): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle($size, 1), new SvgImageBackEnd()));
        $svg = $writer->writeString(self::payload($employeeId), 'UTF-8', ErrorCorrectionLevel::M());

        // Drop the XML declaration so the SVG can be placed inside HTML.
        return preg_replace('/^<\?xml[^>]*>\s*/', '', $svg);
    }

    /**
     * Returns the employee ID for a valid code, or null.
     */
    public static function parse(string $code): ?string
    {
        $parts = explode(':', trim($code));
        if (count($parts) !== 3 || $parts[0] !== self::PREFIX || !ctype_digit($parts[1])) {
            return null;
        }

        $base = $parts[0] . ':' . $parts[1];
        if (!hash_equals(self::sign($base), $parts[2])) {
            return null;
        }

        return $parts[1];
    }

    private static function sign(string $base): string
    {
        $secret = config('services.qr.secret') ?: config('app.key');
        return substr(hash_hmac('sha256', $base, $secret), 0, 16);
    }
}
