<?php

namespace App\Support;

use App\Models\Employee;
use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/**
 * The text inside an employee's QR code: "SMNHS2:<employee id>:<card number>:<signature>".
 *
 * The signature stops someone from making a working QR code just by knowing an
 * employee ID. The card number goes up when a lost card is replaced, so the old
 * card stops working without reprinting anyone else's.
 *
 * Cards printed before card numbers existed ("SMNHS1:<id>:<signature>") count
 * as card 1, so they keep working until that employee's card is replaced.
 *
 * Signatures depend on QR_SECRET (or APP_KEY): changing it invalidates every card.
 */
class EmployeeQr
{
    public static function payload(Employee $employee): string
    {
        $base = 'SMNHS2:' . $employee->id . ':' . max(1, (int) $employee->card_version);

        return $base . ':' . self::sign($base);
    }

    /** The employee's QR code as an inline SVG image. */
    public static function svg(Employee $employee, int $size = 220): string
    {
        return self::svgOf(self::payload($employee), $size);
    }

    /** Any text as an inline SVG QR code. */
    public static function svgOf(string $text, int $size = 220): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle($size, 1), new SvgImageBackEnd()));
        $svg = $writer->writeString($text, 'UTF-8', ErrorCorrectionLevel::M());

        // Drop the XML declaration so the SVG can be placed inside HTML.
        return preg_replace('/^<\?xml[^>]*>\s*/', '', $svg);
    }

    /**
     * Reads a scanned code.
     *
     * @return array{id: string, version: int}|null null if the code is not a genuine SMNHS card
     */
    public static function parse(string $code): ?array
    {
        $parts = explode(':', trim($code));

        if (count($parts) === 3 && $parts[0] === 'SMNHS1' && ctype_digit($parts[1])) {
            $base = $parts[0] . ':' . $parts[1];
            $version = 1;
        } elseif (count($parts) === 4 && $parts[0] === 'SMNHS2' && ctype_digit($parts[1]) && ctype_digit($parts[2])) {
            $base = $parts[0] . ':' . $parts[1] . ':' . $parts[2];
            $version = (int) $parts[2];
        } else {
            return null;
        }

        if (!hash_equals(self::sign($base), (string) end($parts))) {
            return null;
        }

        return ['id' => $parts[1], 'version' => $version];
    }

    /** Signature for card text; the prefix in $base keeps employee and learner cards apart. */
    public static function sign(string $base): string
    {
        $secret = config('services.qr.secret') ?: config('app.key');

        return substr(hash_hmac('sha256', $base, $secret), 0, 16);
    }
}
