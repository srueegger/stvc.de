<?php

namespace App\Import\Legacy;

use Carbon\CarbonImmutable;

/**
 * Dekodiert die Textfelder der alten Website (rawurlencode, Windows-1252, HTML-Entities).
 * plain() and html() remove e-mail addresses and mailto links (see stripEmails()).
 */
class LegacyText
{
    /**
     * An e-mail address; "@" also entity- or URL-encoded, optionally with "mailto:" in front.
     */
    public const EMAIL = '/(?:mailto:)?[A-Za-z0-9._%+-]+(?:@|&#0*64;|&#x0*40;|%40|&commat;)[A-Za-z0-9-]+(?:\.[A-Za-z0-9-]+)+/i';

    /** Addresses and mailto links removed by plain()/html() since the last takeRemovedEmails(). */
    private static int $removedEmails = 0;

    /**
     * Number of e-mail addresses/mailto links removed by plain() and html() since the
     * last call; resets the counter (importers warn per record with it).
     */
    public static function takeRemovedEmails(): int
    {
        $count = self::$removedEmails;
        self::$removedEmails = 0;

        return $count;
    }

    /**
     * Removes e-mail addresses (raw or with an encoded "@": &#64;, &#x40;, %40, &commat;)
     * and unwraps mailto links, keeping the link text unless it is itself an address.
     * $count is increased by the number of removed addresses and links.
     */
    public static function stripEmails(string $text, int &$count = 0): string
    {
        if (! preg_match('/@|&#0*64;|&#x0*40;|%40|&commat;|mailto:/i', $text)) {
            return $text;
        }

        $text = (string) preg_replace_callback('#<a\b([^>]*)>(.*?)</a\s*>#is', function (array $m) use (&$count): string {
            if (! self::isMailtoTag($m[1])) {
                return $m[0];
            }

            $count++;
            $label = trim(html_entity_decode(strip_tags($m[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

            return $label === '' || preg_match(self::EMAIL, $label, $hit) && $hit[0] === $label ? '' : $m[2];
        }, $text);

        // Unclosed mailto links: drop the opening tag.
        $text = (string) preg_replace_callback('#<a\b([^>]*)>#i', function (array $m) use (&$count): string {
            if (! self::isMailtoTag($m[1])) {
                return $m[0];
            }

            $count++;

            return '';
        }, $text);

        $text = (string) preg_replace(self::EMAIL, '', $text, -1, $removed);
        $count += $removed;

        return $text;
    }

    private static function isMailtoTag(string $attributes): bool
    {
        return (bool) preg_match('/\bhref\s*=\s*["\']?\s*mailto:/i', html_entity_decode($attributes, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    private static function strip(string $text): string
    {
        $count = 0;
        $text = self::stripEmails($text, $count);
        self::$removedEmails += $count;

        return $text;
    }

    public static function plain(?string $raw): ?string
    {
        $text = self::decode($raw);

        if ($text === null) {
            return null;
        }

        $text = self::strip($text);
        $text = preg_replace('/<\s*br\s*\/?\s*>/i', "\n", $text);
        $text = preg_replace('/<\s*\/\s*(p|div|li|h[1-6]|blockquote)\s*>(?![ \t]*\n)/i', "\n", $text);
        $text = preg_replace(['/<!--.*?-->/s', '#</?[a-zA-Z][a-zA-Z0-9]*(?:\s[^<>]*)?/?>#'], '', $text);
        $text = str_replace(["\r\n", "\r", "\u{00A0}"], ["\n", "\n", ' '], $text);
        $text = preg_replace('/[ \t]+/', ' ', $text);
        $text = preg_replace('/ ?\n ?/', "\n", $text);
        $text = preg_replace('/\n{3,}/', "\n\n", $text);
        $text = trim(preg_replace('/[ \t]{2,}/', ' ', self::strip(self::decodeDoubleEncoded($text))));

        return $text === '' ? null : $text;
    }

    public static function html(?string $raw): ?string
    {
        $text = self::decode($raw);

        if ($text === null) {
            return null;
        }

        $text = trim(str_replace(["\r\n", "\r"], "\n", self::strip(self::formattingCodes($text))));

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

    /**
     * Only decodes (rawurldecode, Windows-1252, entities): no tag or e-mail removal.
     */
    public static function decode(?string $raw): ?string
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

        return html_entity_decode(self::upperCaseEntities($bytes), ENT_QUOTES | ENT_HTML401, 'UTF-8');
    }

    /**
     * "&UUML;" (old upper-case texts) is no HTML entity; "&Uuml;" is. Also when it was
     * encoded once more ("&amp;UUML;"), which is never meant literally.
     */
    private static function upperCaseEntities(string $text): string
    {
        return (string) preg_replace_callback('/&(?:amp;)?([A-Z])([A-Z]+);/', function (array $m): string {
            $candidate = '&'.$m[1].strtolower($m[2]).';';

            return html_entity_decode($candidate, ENT_QUOTES | ENT_HTML401, 'UTF-8') !== $candidate ? $candidate : $m[0];
        }, $text);
    }

    /**
     * Some plain texts were encoded twice ("&amp;quot;"); after the first pass they still
     * hold entities. Plain text is never HTML, so a second pass is safe.
     */
    private static function decodeDoubleEncoded(string $text): string
    {
        if (! preg_match('/&(?:[a-zA-Z]+|#\d+);/', $text)) {
            return $text;
        }

        return html_entity_decode(self::upperCaseEntities($text), ENT_QUOTES | ENT_HTML401, 'UTF-8');
    }

    /**
     * Formatting codes of the old editorial system (redaktionssystem/funktionen_darstellung.inc.php
     * vorbereiten() and community/funktionen/formatierungscodes.php), already entity-decoded.
     * Media placeholders ({m}, {media}) are left for the MediaImporter. Colours, font sizes and
     * table codes ({t}/{sp}/{ze}, never rendered as table by the old site) keep only their text;
     * e-mail codes keep only the link text (no addresses in the content).
     */
    private static function formattingCodes(string $text): string
    {
        if (! str_contains($text, '{')) {
            return $text;
        }

        $attr = '(?:"|&quot;)(.*?)(?:"|&quot;)';

        $rules = [
            '/\{f\}(.*?)\{\.f\}/si' => '<strong>$1</strong>',
            '/\{k\}(.*?)\{\.k\}/si' => '<em>$1</em>',
            '/\{u\}(.*?)\{\.u\}/si' => '$1',
            // Older spelling of bold/italic: "{f Text f}", "{k Text k}".
            '/\{k (.*?) k\}/s' => '<em>$1</em>',
            '/\{f (.*?) f\}/s' => '<strong>$1</strong>',
            '/\{l ziel=\s*(?:<br\s*\/?>\s*)?'.$attr.'\}(.*?)\{\.l\}/si' => '<a href="$1">$2</a>',
            '/\{email an='.$attr.'\}(.*?)\{\.email\}/si' => '$2',
            '/\{b quelle='.$attr.'\}/si' => '<img src="$1" alt="">',
            '/\{c farbe='.$attr.'\}(.*?)\{\.c\}/si' => '$2',
            '/\{s (?:zahl|art)='.$attr.'\}(.*?)\{\.s\}/si' => '$2',
            '/\{zt\}(.*?)\{\.zt\}/si' => '<blockquote>$1</blockquote>',
            '/\{kb\}(.*?)\{\.kb\}/si' => '<blockquote><strong>Kommentar:</strong><br>$1</blockquote>',
            '/\{eb\}(.*?)\{\.eb\}/si' => '<blockquote><strong>Erklärung:</strong><br>$1</blockquote>',
            '/\{z\}/i' => '<br>',
            '/\{ln\}/i' => '',
            '/\{\.(sp|ze)\}\s*\{\1\}/i' => ' | ',
            '/\{\.?(t|sp|ze)\}/i' => '',
        ];

        return (string) preg_replace(array_keys($rules), array_values($rules), $text);
    }
}
