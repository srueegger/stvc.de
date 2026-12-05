<?php

namespace App\Enums;

enum ArticleType: string
{
    case News = 'news';
    case Focus = 'focus';
    case Review = 'review';
    case Special = 'special';

    public function label(): string
    {
        return match ($this) {
            self::News => 'News',
            self::Focus => 'Fokus',
            self::Review => 'Rezension',
            self::Special => 'Special',
        };
    }

    public function pluralLabel(): string
    {
        return match ($this) {
            self::News => 'News',
            self::Focus => 'Kolumnen',
            self::Review => 'Rezensionen',
            self::Special => 'Specials',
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
