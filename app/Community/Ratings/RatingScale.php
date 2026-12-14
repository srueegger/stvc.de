<?php

namespace App\Community\Ratings;

/** The ten levels of a rating with the names of the legacy system (bewertungen_bezeichnungen). */
final class RatingScale
{
    public const MIN = 1;

    public const MAX = 10;

    public const OPINION_MAX = 1000;

    private const LABELS = [
        1 => 'Grauenhaft',
        2 => 'Zwielichtig',
        3 => 'Egoistisch',
        4 => 'Launisch',
        5 => 'Ganz OK',
        6 => 'Nett',
        7 => 'Freundlich',
        8 => 'Liebenswert',
        9 => 'Vorbildlich',
        10 => 'Perfekt',
    ];

    public static function label(int $score): string
    {
        return self::LABELS[max(self::MIN, min(self::MAX, $score))];
    }

    /** @return array<int, string> */
    public static function labels(): array
    {
        return self::LABELS;
    }
}
