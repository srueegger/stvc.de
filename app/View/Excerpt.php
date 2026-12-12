<?php

namespace App\View;

use App\Support\PlainText;

/**
 * Short plain-text teaser from rich text or plain text.
 */
final class Excerpt
{
    /**
     * Plain text (PlainText::from) shortened at a word boundary with "…"; the
     * result including "…" never exceeds $limit characters. Empty → null.
     */
    public static function from(?string $htmlOrText, int $limit = 160): ?string
    {
        if ($htmlOrText === null) {
            return null;
        }

        $text = PlainText::from($htmlOrText);

        if ($text === '') {
            return null;
        }

        if (mb_strlen($text) <= $limit) {
            return $text;
        }

        // One character is reserved for "…"; the character after the cut decides
        // whether the last word is complete.
        $available = max(1, $limit - 1);
        $cut = mb_substr($text, 0, $available + 1);
        $space = mb_strrpos($cut, ' ');
        $cut = $space === false || $space === 0 ? mb_substr($text, 0, $available) : mb_substr($cut, 0, $space);

        return rtrim($cut, " \t\n\r\0\x0B,;:-–").'…';
    }
}
