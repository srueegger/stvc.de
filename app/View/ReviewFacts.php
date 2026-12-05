<?php

namespace App\View;

use App\Enums\ReviewSubjectType;
use App\Models\ReviewSubject;
use Illuminate\Support\Carbon;
use Illuminate\Support\Number;
use Illuminate\Support\Str;

/**
 * Presentation data of a review subject: labelled detail rows and sub-scores.
 */
final class ReviewFacts
{
    private const DETAIL_LABELS = [
        'isbn' => 'ISBN',
        'pages' => 'Seiten',
        'price' => 'Preis',
        'volume' => 'Band',
        'year' => 'Jahr',
        'country' => 'Land',
        'runtime' => 'Laufzeit',
        'director' => 'Regie',
        'cast' => 'Darsteller',
        'original_title' => 'Originaltitel',
        'developer' => 'Entwickler',
        'genre' => 'Genre',
        'release' => 'Erscheinungstermin',
        'website' => 'Website',
        'min_hardware' => 'Mindestanforderungen',
        'recommended_hardware' => 'Empfohlene Hardware',
    ];

    private const SCORE_LABELS = [
        'action' => 'Action',
        'spannung' => 'Spannung',
        'humor' => 'Humor',
        'erotik' => 'Erotik',
        'anspruch' => 'Anspruch',
        'grafik' => 'Grafik',
        'sound' => 'Sound',
        'bedienung' => 'Bedienung',
        'spieltiefe' => 'Spieltiefe',
        'multiplayer' => 'Mehrspieler',
    ];

    /**
     * @return list<array{label: string, value: string, url: string|null}>
     */
    public static function details(ReviewSubject $subject): array
    {
        $rows = [];

        foreach ((array) $subject->details as $key => $raw) {
            $value = self::text($raw);

            if ($value === null) {
                continue;
            }

            $key = (string) $key;
            $url = null;

            if ($key === 'website' && preg_match('#^https?://\S+$#i', $value) === 1) {
                $url = $value;
            }

            $rows[] = [
                'label' => self::detailLabel($key, $subject->type),
                'value' => self::detailValue($key, $raw, $value),
                'url' => $url,
            ];
        }

        return $rows;
    }

    /**
     * @return list<array{label: string, value: string, max: int|null}>
     */
    public static function scores(ReviewSubject $subject): array
    {
        $scale = config('stvc.review_scales.'.$subject->type->value);
        $scale = is_int($scale) ? $scale : null;
        $rows = [];

        foreach ((array) $subject->scores as $key => $raw) {
            $value = self::text($raw);

            if ($value === null) {
                continue;
            }

            $isWhole = is_int($raw) || (is_string($raw) && preg_match('/^\d+$/', trim($raw)) === 1);

            $rows[] = [
                'label' => self::SCORE_LABELS[$key] ?? Str::ucfirst((string) $key),
                'value' => $value,
                'max' => $scale !== null && $isWhole && (int) $value >= 0 && (int) $value <= $scale ? $scale : null,
            ];
        }

        return $rows;
    }

    private static function detailLabel(string $key, ReviewSubjectType $type): string
    {
        if ($key === 'publisher') {
            return $type === ReviewSubjectType::Game ? 'Publisher' : 'Verlag';
        }

        return self::DETAIL_LABELS[$key] ?? Str::ucfirst($key);
    }

    private static function detailValue(string $key, mixed $raw, string $value): string
    {
        if ($key === 'price' && is_numeric($raw)) {
            return Number::currency((float) $raw, 'EUR', 'de');
        }

        if ($key === 'runtime' && is_numeric($raw)) {
            return Number::format((float) $raw, maxPrecision: 0, locale: 'de').' Min.';
        }

        if ($key === 'release') {
            // Nur ein vollstaendiges Y-m-d wird formatiert; alles andere bleibt Rohtext.
            $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 ? Carbon::createFromFormat('!Y-m-d', $value) : false;

            return $date !== false && $date->format('Y-m-d') === $value
                ? $date->locale('de')->isoFormat('D. MMMM YYYY')
                : $value;
        }

        return $value;
    }

    private static function text(mixed $raw): ?string
    {
        if (is_array($raw)) {
            $raw = implode(', ', array_filter(array_map(self::text(...), $raw)));
        }

        if (is_bool($raw) || ! is_scalar($raw)) {
            return null;
        }

        $text = trim((string) $raw);

        return $text === '' ? null : $text;
    }
}
