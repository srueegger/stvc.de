<?php

namespace App\Forum;

/**
 * Smiley graphics of the legacy forum. Used only to convert old posts; new posts have no
 * smiley codes (emojis are plain Unicode text).
 */
class Smileys
{
    /** @var list<string> */
    public const CODES = [
        'bloed', 'rollendlachen', 'boese', 'troesten', 'haemischlachen', 'verdrehen', 'klatschen', 'weinen',
        'loben', 'zustimmen', 'lol', 'zwinkern', 'wallbash', 'froehlich', 'hallo', 'titten', 'bier',
    ];

    /** Mod signs: need the closing colon; value is the alt text. */
    public const SIGNS = [
        'closed' => 'Geschlossen',
        'edit' => 'Bearbeitet',
        'verschoben' => 'Verschoben',
        'verbunden' => 'Verbunden',
    ];

    private static ?string $legacyPattern = null;

    /**
     * Legacy rule: ":name" case-insensitive, no word boundary, longest names first;
     * mod signs need ":name:". Output is an img tag; the text is expected to be escaped HTML.
     */
    public static function replaceLegacy(string $text): string
    {
        return preg_replace_callback(
            self::legacyPattern(),
            function (array $m): string {
                if (($m[1] ?? '') !== '') {
                    $name = strtolower($m[1]);

                    return '<img src="/images/forum/modschilder/'.$name.'.jpeg" alt="'.self::SIGNS[$name].'">';
                }

                $name = strtolower($m[2]);

                return '<img src="/images/forum/smileys/'.$name.'.gif" alt=":'.$name.'">';
            },
            $text,
        ) ?? $text;
    }

    /** Built once: the import calls replaceLegacy() for every text section of every post. */
    private static function legacyPattern(): string
    {
        if (self::$legacyPattern !== null) {
            return self::$legacyPattern;
        }

        $codes = self::CODES;
        usort($codes, fn (string $a, string $b) => strlen($b) <=> strlen($a));

        $signs = implode('|', array_keys(self::SIGNS));
        $smileys = implode('|', array_map('preg_quote', $codes));

        return self::$legacyPattern = "/:(?:({$signs}):|({$smileys}))/i";
    }
}
