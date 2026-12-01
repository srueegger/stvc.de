<?php

namespace App\Enums;

enum ReviewSubjectType: string
{
    case Book = 'book';
    case Film = 'film';
    case Game = 'game';

    public function label(): string
    {
        return match ($this) {
            self::Book => 'Buch',
            self::Film => 'Film',
            self::Game => 'Spiel',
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
