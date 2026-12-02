<?php

namespace App\Import\Legacy;

use Carbon\CarbonImmutable;

/**
 * Dekodiert die Textfelder der alten Website (rawurlencode, Windows-1252, HTML-Entities).
 */
class LegacyText
{
    public static function plain(?string $raw): ?string
    {
        $text = self::decode($raw);

        if ($text === null) {
            return null;
        }

        $text = preg_replace('/<\s*br\s*\/?\s*>/i', "\n", $text);
        $text = preg_replace('/<\s*\/\s*(p|div|li|h[1-6]|blockquote)\s*>(?![ \t]*\n)/i', "\n", $text);
        $text = preg_replace(['/<!--.*?-->/s', '#</?[a-zA-Z][a-zA-Z0-9]*(?:\s[^<>]*)?/?>#'], '', $text);
        $text = str_replace(["\r\n", "\r", "\u{00A0}"], ["\n", "\n", ' '], $text);
        $text = preg_replace('/[ \t]+/', ' ', $text);
        $text = preg_replace('/ ?\n ?/', "\n", $text);
        $text = preg_replace('/\n{3,}/', "\n\n", $text);
        $text = trim($text);

        return $text === '' ? null : $text;
    }

    public static function html(?string $raw): ?string
    {
        $text = self::decode($raw);

        if ($text === null) {
            return null;
        }

        $text = trim(str_replace(["\r\n", "\r"], "\n", $text));

        if ($text === '') {
            return null;
        }

        $html = '';
        $offset = 0;
        $depth = 0;
        $blockStart = 0;

        preg_match_all('#<\s*(/?)\s*(?:p|div|ul|ol|li|h[1-6]|table|blockquote|pre)\b[^>]*>#i', $text, $tags, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

        foreach ($tags as $tag) {
            [$full, $position] = $tag[0];
            $closing = $tag[1][0] === '/';

            if ($depth === 0 && $closing) {
                continue; // stray closing tag
            }

            if ($depth === 0) {
                $html .= self::paragraphs(substr($text, $offset, $position - $offset));
                $blockStart = $position;
            }

            $depth = max(0, $depth + ($closing ? -1 : 1));

            if ($depth === 0) {
                $end = $position + strlen($full);
                $html .= substr($text, $blockStart, $end - $blockStart);
                $offset = $end;
            }
        }

        if ($depth > 0) {
            // Unclosed block: take the rest verbatim.
            $html .= substr($text, $blockStart);
        } else {
            $html .= self::paragraphs(substr($text, $offset));
        }

        return $html === '' ? null : $html;
    }

    private static function paragraphs(string $text): string
    {
        $html = '';

        foreach (preg_split('/\n[ \t]*\n\s*/', trim($text)) as $paragraph) {
            $paragraph = trim($paragraph);

            if ($paragraph === '') {
                continue;
            }

            $html .= '<p>'.implode('<br>', array_map('trim', explode("\n", $paragraph))).'</p>';
        }

        return $html;
    }

    public static function timestamp(int|string|null $unix): ?CarbonImmutable
    {
        if ($unix === null || $unix === '' || ! is_numeric($unix) || (int) $unix === 0) {
            return null;
        }

        return CarbonImmutable::createFromTimestamp((int) $unix, config('app.timezone'));
    }

    public static function germanDate(?string $value): ?CarbonImmutable
    {
        if ($value === null || ! preg_match('/^\s*(\d{1,2})\.(\d{1,2})\.(\d{4})\s*$/', $value, $m)) {
            return null;
        }

        [, $day, $month, $year] = array_map('intval', $m);

        if ($year < 1 || ! checkdate($month, $day, $year)) {
            return null;
        }

        return CarbonImmutable::create($year, $month, $day, 0, 0, 0, config('app.timezone'));
    }

    public static function hasResidue(string $text): bool
    {
        return (bool) preg_match('/%[0-9A-F]{2}|&[a-zA-Z]+;|&#\d+;/', $text);
    }

    private static function decode(?string $raw): ?string
    {
        if ($raw === null || trim($raw) === '') {
            return null;
        }

        $bytes = rawurldecode($raw);

        // Bereits gueltiges UTF-8 mit Mehrbytezeichen nicht doppelt konvertieren.
        $hasHighBytes = preg_match('/[\x80-\xFF]/', $bytes) === 1;

        if ($hasHighBytes && ! mb_check_encoding($bytes, 'UTF-8')) {
            $bytes = mb_convert_encoding($bytes, 'UTF-8', 'Windows-1252');
        }

        return html_entity_decode($bytes, ENT_QUOTES | ENT_HTML401, 'UTF-8');
    }
}
