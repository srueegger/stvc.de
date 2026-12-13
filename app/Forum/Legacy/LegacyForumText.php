<?php

namespace App\Forum\Legacy;

/**
 * Text fields of the legacy forum database: rawurlencode() of already HTML-escaped text,
 * raw bytes in Windows-1252, newlines as %0D%0A (community/forum/funktionen.php formatieren()).
 */
class LegacyForumText
{
    /**
     * Decodes a legacy forum text field to plain UTF-8 text with "\n" newlines.
     * Used for titles, descriptions, category and forum names, post subjects and as
     * first step of the post body conversion.
     */
    public static function decode(?string $raw): string
    {
        if ($raw === null || $raw === '') {
            return '';
        }

        $bytes = rawurldecode(str_replace(['%0D%0A', '%0A', '%0D', '%5C'], ["\n", "\n", "\n", ''], $raw));

        if (preg_match('/[\x80-\xFF]/', $bytes)) {
            $bytes = mb_convert_encoding($bytes, 'UTF-8', 'Windows-1252');
        }

        $text = html_entity_decode($bytes, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        // "&curren;" next to a digit is a Euro sign typed on an ISO-8859-15 page.
        if (str_contains($text, '¤')) {
            $text = (string) preg_replace('/(?<=\d)¤|¤(?=\d)/u', '€', $text);
        }

        return trim(str_replace(["\r\n", "\r"], "\n", $text));
    }
}
