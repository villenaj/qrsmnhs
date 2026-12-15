<?php

namespace App\Support;

use App\Models\Student;

/**
 * The text inside a learner's QR code: "SMNHSL1:<student id>:<card number>:<signature>".
 *
 * Signed like employee cards (see EmployeeQr), with its own prefix, so a learner
 * card can never be read as an employee card or the other way round.
 */
class StudentQr
{
    public const PREFIX = 'SMNHSL1';

    public static function payload(Student $student): string
    {
        $base = self::PREFIX . ':' . $student->id . ':' . max(1, (int) $student->card_version);

        return $base . ':' . EmployeeQr::sign($base);
    }

    public static function svg(Student $student, int $size = 220): string
    {
        return EmployeeQr::svgOf(self::payload($student), $size);
    }

    /** @return array{id: string, version: int}|null null if the code is not a genuine learner card */
    public static function parse(string $code): ?array
    {
        $parts = explode(':', trim($code));
        if (count($parts) !== 4 || $parts[0] !== self::PREFIX || !ctype_digit($parts[1]) || !ctype_digit($parts[2])) {
            return null;
        }

        $base = $parts[0] . ':' . $parts[1] . ':' . $parts[2];
        if (!hash_equals(EmployeeQr::sign($base), $parts[3])) {
            return null;
        }

        return ['id' => $parts[1], 'version' => (int) $parts[2]];
    }
}
