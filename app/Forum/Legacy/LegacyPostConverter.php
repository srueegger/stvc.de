<?php

namespace App\Forum\Legacy;

use App\Forum\ForumHtml;
use App\Forum\Smileys;
use App\Import\Legacy\LegacyText;
use Closure;

/**
 * Converts a legacy forum post body (formatting codes of community/funktionen/formatierungscodes.php)
 * into filtered HTML. The decoded text is escaped first; codes are then recognised as tokens on the
 * escaped text and built into balanced HTML, so user text never becomes markup.
 */
class LegacyPostConverter
{
    /** Opening codes (lower case, escaped form) => element key. */
    private const OPEN = [
        '{f}' => 'strong', '&lt;fett&gt;' => 'strong',
        '{k}' => 'em', '&lt;kursiv&gt;' => 'em',
        '{u}' => 'u', '&lt;unterstrichen&gt;' => 'u',
        '{zt}' => 'quote', '&lt;zitat&gt;' => 'quote',
        '{sp}' => 'spoiler',
    ];

    /** Closing codes (lower case, escaped form) => element key. */
    private const CLOSE = [
        '{.f}' => 'strong', '&lt;/fett&gt;' => 'strong',
        '{.k}' => 'em', '&lt;/kursiv&gt;' => 'em',
        '{.u}' => 'u', '&lt;/unterstrichen&gt;' => 'u',
        '{.zt}' => 'quote', '&lt;/zitat&gt;' => 'quote',
        '{.sp}' => 'spoiler',
        '{.l}' => 'link',
        '{.c}' => 'colour',
        '{.s}' => 'font',
        '{.email}' => 'email',
    ];

    /** Element key => [opening HTML, closing HTML, is block]. */
    private const ELEMENTS = [
        'strong' => ['<strong>', '</strong>', false],
        'em' => ['<em>', '</em>', false],
        'u' => ['<u>', '</u>', false],
        'quote' => ['<blockquote>', '</blockquote>', true],
        'spoiler' => ['<details><summary>Spoiler anzeigen</summary>', '</details>', true],
    ];

    /** Token types: the outer named groups of pattern(). */
    private const TYPES = [
        'newline', 'open', 'close', 'br', 'hr', 'link', 'colour', 'font', 'email',
        'image', 'oldimage', 'url', 'mail', 'media', 'drop',
    ];

    private static ?string $pattern = null;

    private string $html = '';

    /** @var list<array{0: string, 1: string, 2: string, 3: bool}> open elements: [key, opening HTML, closing HTML, is block] */
    private array $stack = [];

    /** A top-level paragraph is open. */
    private bool $paragraph = false;

    /** Line breaks at top level, written only when more content follows in the paragraph. */
    private int $breaks = 0;

    private function __construct(private readonly Closure $postUrl) {}

    /**
     * @param  (callable(int): string)|null  $postUrl  URL of an imported post by legacy id; default /forum/beitrag/{id}
     */
    public static function toHtml(?string $raw, ?callable $postUrl = null): string
    {
        $text = LegacyForumText::decode($raw);

        if ($text === '') {
            return '';
        }

        $postUrl = $postUrl === null
            ? static fn (int $id): string => '/forum/beitrag/'.$id
            : Closure::fromCallable($postUrl);

        $html = (new self($postUrl))->render(self::escape($text));

        return ForumHtml::clean(LegacyText::stripEmails($html));
    }

    private function render(string $escaped): string
    {
        preg_match_all(self::pattern(), $escaped, $tokens, PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL);

        $offset = 0;

        foreach ($tokens as $token) {
            [$code, $position] = $token[0];

            if ($position > $offset) {
                $this->text(substr($escaped, $offset, $position - $offset));
            }

            $offset = $position + strlen($code);

            foreach (self::TYPES as $type) {
                if ($token[$type][0] !== null) {
                    $this->token($type, $code, $token);
                    break;
                }
            }
        }

        if ($offset < strlen($escaped)) {
            $this->text(substr($escaped, $offset));
        }

        while ($this->stack !== []) {
            $this->html .= array_pop($this->stack)[2];
        }

        $this->closeParagraph();

        return $this->html;
    }

    /**
     * @param  array<int|string, mixed>  $match
     */
    private function token(string $type, string $code, array $match): void
    {
        $group = fn (string $name): string => (string) $match[$name][0];

        switch ($type) {
            case 'newline':
                $count = substr_count($code, "\n");
                if ($this->stack === [] && $count > 1) {
                    $this->closeParagraph();
                } else {
                    for ($i = 0; $i < $count; $i++) {
                        $this->lineBreak();
                    }
                }
                break;
            case 'open':
                $key = self::OPEN[strtolower($code)];
                [$open, $close, $block] = self::ELEMENTS[$key];
                $block ? $this->openBlock($key, $open, $close) : $this->openInline($key, $open, $close);
                break;
            case 'close':
                $this->close(self::CLOSE[strtolower($code)], $code);
                break;
            case 'br':
                $this->lineBreak();
                break;
            case 'hr':
                if ($this->stack === []) {
                    $this->closeParagraph();
                }
                $this->html .= '<hr>';
                break;
            case 'link':
                $href = $this->linkTarget($group('href'));
                $href === null
                    ? $this->openInline('link', '', '')
                    : $this->openInline('link', '<a href="'.self::escape($href).'">', '</a>');
                break;
            case 'colour':
            case 'font':
            case 'email':
                $this->openInline($type, '', '');
                break;
            case 'image':
                $this->image($group('src'));
                break;
            case 'oldimage':
                $this->image($group('oldsrc'));
                break;
            case 'url':
                $this->link($group('urlhref'), self::smileys($group('urlname')));
                break;
            case 'mail':
                $this->text($group('mailname'));
                break;
            case 'media':
                $this->link($group('mediaurl'), $group('mediaurl'));
                break;
            default: // drop: banner and easter egg codes
        }
    }

    private function text(string $escaped): void
    {
        if ($this->stack === [] && trim($escaped) === '') {
            if ($this->paragraph && $this->breaks === 0) {
                $this->html .= $escaped;
            }

            return;
        }

        $this->inline(self::smileys($escaped));
    }

    /** Appends inline content; at top level it opens a paragraph or writes the pending breaks first. */
    private function inline(string $html): void
    {
        if ($this->stack === []) {
            if ($this->paragraph) {
                $this->html .= str_repeat('<br>', $this->breaks);
            } else {
                $this->html .= '<p>';
                $this->paragraph = true;
            }

            $this->breaks = 0;
        }

        $this->html .= $html;
    }

    private function lineBreak(): void
    {
        if ($this->stack !== []) {
            $this->html .= '<br>';
        } elseif ($this->paragraph) {
            $this->breaks++;
        }
    }

    private function openInline(string $key, string $open, string $close): void
    {
        $this->inline($open);
        $this->stack[] = [$key, $open, $close, false];
    }

    private function openBlock(string $key, string $open, string $close): void
    {
        if ($this->stack === []) {
            $this->closeParagraph();
        }

        $this->html .= $open;
        $this->stack[] = [$key, $open, $close, true];
    }

    /**
     * Closes the innermost open element with this key. Elements opened inside it (crossed
     * nesting) are closed first and re-opened afterwards, so their own closing codes still
     * match. Without an open element the code stays as text.
     */
    private function close(string $key, string $code): void
    {
        for ($i = count($this->stack) - 1; $i >= 0; $i--) {
            if ($this->stack[$i][0] === $key) {
                $inner = array_slice($this->stack, $i + 1);
                $this->stack = array_slice($this->stack, 0, $i + 1);

                foreach (array_reverse($inner) as $element) {
                    $this->html .= $element[2];
                }

                $this->html .= array_pop($this->stack)[2];

                foreach ($inner as [$innerKey, $open, $close, $block]) {
                    $block ? $this->openBlock($innerKey, $open, $close) : $this->openInline($innerKey, $open, $close);
                }

                return;
            }
        }

        $this->text($code);
    }

    private function closeParagraph(): void
    {
        if ($this->paragraph) {
            $this->html .= '</p>';
            $this->paragraph = false;
        }

        $this->breaks = 0;
    }

    /** Image code: https sources become images, everything else a link (or text) "Bild: URL". */
    private function image(string $escapedUrl): void
    {
        $url = self::url($escapedUrl);

        if ($url !== null && preg_match('#^https://[^/\s]#i', $url)) {
            $this->inline('<img src="'.self::escape($url).'" alt="Bild">');

            return;
        }

        $this->link($escapedUrl, 'Bild: '.$escapedUrl);
    }

    /** A complete link with already escaped label; without an allowed target only the label. */
    private function link(string $escapedUrl, string $label): void
    {
        $href = $this->linkTarget($escapedUrl);

        $this->inline($href === null ? $label : '<a href="'.self::escape($href).'">'.$label.'</a>');
    }

    /**
     * Allowed link target or null: http, https, mailto or relative. Old site URLs become relative,
     * links to old posts and threads point to the new forum.
     */
    private function linkTarget(string $escapedUrl): ?string
    {
        $url = self::url($escapedUrl);

        if ($url === null || str_starts_with($url, '//')) {
            return null;
        }

        if (preg_match('#^([^/?\#]*):#', $url, $scheme) && ! in_array(strtolower($scheme[1]), ['http', 'https', 'mailto'], true)) {
            return null;
        }

        $url = (string) preg_replace('#^https?://(?:www\.)?voyager-center\.de(?![^/?\#])/?#i', '/', $url);

        if (preg_match('#^/(?:community/forum/)?beitragid-(\d+)\.stvc#i', $url, $post)) {
            return ($this->postUrl)((int) $post[1]);
        }

        if (preg_match('#^/(?:community/forum/)?themaid-(\d+)(?:-seite-\d+)?\.stvc#i', $url, $thread)) {
            return '/forum/thema/'.$thread[1];
        }

        return $url;
    }

    /** Unescaped URL from a code attribute, or null when it cannot be one. */
    private static function url(string $escaped): ?string
    {
        $url = trim(html_entity_decode($escaped, ENT_QUOTES | ENT_HTML5, 'UTF-8'));

        if ($url === '' || preg_match('/[\x00-\x1F\x7F<>\\\\]/', $url)) {
            return null;
        }

        return str_replace([' ', '"'], ['%20', '%22'], $url);
    }

    private static function smileys(string $escaped): string
    {
        return str_contains($escaped, ':') ? Smileys::replaceLegacy($escaped) : $escaped;
    }

    private static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_HTML5 | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * One pattern for all codes, compiled once. Attribute values are quoted with a typed '"'
     * (escaped: &quot;) or a stored entity (escaped: &amp;quot;). The outer named group of each
     * alternative is the token type (see TYPES).
     */
    private static function pattern(): string
    {
        $q = '(?:&quot;|&amp;quot;)';

        return self::$pattern ??= '~'.implode('|', [
            '(?<newline>\n(?:[ \t]*\n)*)',
            '(?<open>\{(?:f|k|u|zt|sp)\}|&lt;(?:fett|kursiv|unterstrichen|zitat)&gt;)',
            '(?<close>\{\.(?:f|k|u|zt|sp|l|c|s|email)\}|&lt;/(?:fett|kursiv|unterstrichen|zitat)&gt;)',
            '(?<br>\{z\}|&lt;br\s*/?\s*&gt;)',
            '(?<hr>\{ln\}|&lt;linie&gt;)',
            '(?<link>\{l\s+ziel=\s*'.$q.'(?<href>[^\n]*?)'.$q.'\s*\})',
            '(?<colour>\{c\s+farbe=\s*'.$q.'[^\n]*?'.$q.'\s*\})',
            '(?<font>\{s\s+(?:zahl|art)=\s*'.$q.'[^\n]*?'.$q.'\s*\})',
            '(?<email>\{email\s+an=\s*'.$q.'[^\n]*?'.$q.'\s*\})',
            '(?<image>\{b\s+quelle=\s*'.$q.'(?<src>[^\n]*?)'.$q.'\s*\})',
            '(?<oldimage>&lt;bild&gt;(?<oldsrc>[^\n]*?)&lt;/bild&gt;)',
            '(?<url>&lt;url\s+name=\s*'.$q.'(?<urlname>[^\n]*?)'.$q.'\s*&gt;(?<urlhref>[^\n]*?)&lt;/url&gt;)',
            '(?<mail>&lt;email\s+name=\s*'.$q.'(?<mailname>[^\n]*?)'.$q.'\s*&gt;[^\n]*?&lt;/email&gt;)',
            '(?<media>\{media\}(?<mediaurl>[^\n]*?)\{[./]media\})',
            '(?<drop>\{banner\}.*?\{\.banner\}|\xC3\xBE\.[0-9A-Za-z]{1,20}\xC3\xBE)',
        ]).'~is';
    }
}
