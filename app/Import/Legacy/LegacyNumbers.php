<?php

namespace App\Import\Legacy;

/**
 * Parser for the number columns of the old viewership tables (struktur_8/9).
 *
 * The real data holds DECIMAL(3,2) columns (dot as separator, viewers in millions,
 * values above 9.99 clamped to 9.99); the parsers additionally accept German notation
 * ('4,21', '12,3 %', '1,2 Mio.') so hand-edited values keep working.
 */
class LegacyNumbers
{
    /** The old DECIMAL(3,2) columns clamp larger values to this maximum. */
    public const CLAMPED = 9.99;

    /**
     * '3,45' / '3.45' / '12,3 %' → 3.45 / 12.3; blank or not parseable → null.
     */
    public static function decimal(int|float|string|null $value): ?float
    {
        if ($value === null) {
            return null;
        }

        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }

        $text = trim(str_replace(['%', "\u{00A0}"], '', $value));

        if ($text === '') {
            return null;
        }

        if (str_contains($text, ',') && str_contains($text, '.')) {
            // '1.234,5' → thousands dots out, decimal comma
            $text = str_replace('.', '', $text);
        }

        $text = str_replace(',', '.', $text);

        return preg_match('/^-?\d+(\.\d+)?$/', $text) ? (float) $text : null;
    }

    /**
     * Viewers as an absolute number. Values below 1000 or with "Mio" are millions
     * ('4,21' → 4210000, '1,2 Mio.' → 1200000), larger values are absolute.
     */
    public static function viewers(int|float|string|null $value): ?int
    {
        if ($value === null) {
            return null;
        }

        $million = false;

        if (is_string($value)) {
            $million = (bool) preg_match('/\bmio\b\.?/i', $value);
            $value = trim(preg_replace('/\bmio\b\.?/i', '', $value));
        }

        $number = self::decimal($value);

        if ($number === null || $number < 0) {
            return null;
        }

        return (int) round(($million || $number < 1000) ? $number * 1_000_000 : $number);
    }

    /**
     * Whole-number rank ≥ 1; everything else ('n/a', '0', '3,5') → null.
     */
    public static function rank(int|float|string|null $value): ?int
    {
        $text = trim((string) $value);

        return preg_match('/^\d+$/', $text) && (int) $text >= 1 ? (int) $text : null;
    }

    public static function isBlank(int|float|string|null $value): bool
    {
        return $value === null || trim((string) $value) === '';
    }

    /**
     * True for the clamp value of the old DECIMAL(3,2) columns (the real figure was larger).
     */
    public static function isClamped(?float $value): bool
    {
        return $value !== null && abs($value - self::CLAMPED) < 0.0001;
    }
}
