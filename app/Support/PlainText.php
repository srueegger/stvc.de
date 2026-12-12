<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Plain text from rich text or plain text, shared by teasers (Excerpt) and the
 * search index (PublishedSearchable).
 */
final class PlainText
{
    /**
     * Real markup only: comments and tags that start with a letter ("<p", "</b",
     * "<br/>"). A "<" followed by a space or digit ("a < b", "3<4") is text.
     */
    private const MARKUP = '/<!--.*?-->|<\/?[a-z][a-z0-9-]*(?:\s[^<>]*)?\/?>/isu';

    /**
     * Tags are replaced by spaces so adjacent paragraphs do not run together.
     * Markup is stripped before and after entity decoding, so entity-encoded
     * markup (&lt;b&gt;) does not end up as a literal tag either. Whitespace is
     * collapsed.
     */
    public static function from(string $html): string
    {
        $text = self::stripMarkup($html);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return Str::squish(self::stripMarkup($text));
    }

    private static function stripMarkup(string $text): string
    {
        return preg_replace(self::MARKUP, ' ', $text) ?? '';
    }
}
