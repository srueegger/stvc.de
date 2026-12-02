<?php

namespace App\View;

use Illuminate\Support\Str;

/**
 * Short plain-text teaser from rich text or plain text.
 */
final class Excerpt
{
    /**
     * Strips markup (also entity-encoded markup), decodes entities, collapses
     * whitespace and shortens at a word boundary with "…". Empty → null.
     */
    public static function from(?string $htmlOrText, int $limit = 160): ?string
    {
        if ($htmlOrText === null) {
            return null;
        }

        $text = preg_replace('/<[^>]*>/', ' ', $htmlOrText) ?? '';
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/<[^>]*>/', ' ', strip_tags($text)) ?? '';
        $text = Str::squish($text);

        if ($text === '') {
            return null;
        }

        if (mb_strlen($text) <= $limit) {
            return $text;
        }

        $cut = mb_substr($text, 0, $limit + 1);
        $space = mb_strrpos($cut, ' ');
        $cut = $space === false || $space === 0 ? mb_substr($text, 0, $limit) : mb_substr($cut, 0, $space);

        return rtrim($cut, " \t\n\r\0\x0B,;:-–").'…';
    }
}
