<?php

namespace App\Community\Friends;

/** The five levels of a confirmed friendship (legacy names and band colours). */
enum FriendLevel: int
{
    case Friendship = 1;
    case Casual = 2;
    case Good = 3;
    case Close = 4;
    case Deepest = 5;

    public const MAX = 5;

    public function label(): string
    {
        return match ($this) {
            self::Friendship => 'Freundschaft',
            self::Casual => 'Lockere Freundschaft',
            self::Good => 'Gute Freundschaft',
            self::Close => 'Enge Freundschaft',
            self::Deepest => 'Tiefste Freundschaft',
        };
    }

    /** CSS class of the colour band: white, yellow, green, blue, red. The label carries the meaning. */
    public function color(): string
    {
        return 'friends-level-'.$this->value;
    }
}
