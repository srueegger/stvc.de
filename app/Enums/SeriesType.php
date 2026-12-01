<?php

namespace App\Enums;

enum SeriesType: string
{
    case Series = 'series';
    case FilmSeries = 'film_series';

    public function label(): string
    {
        return match ($this) {
            self::Series => 'Serie',
            self::FilmSeries => 'Filmreihe',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $type) => [$type->value => $type->label()])->all();
    }
}
