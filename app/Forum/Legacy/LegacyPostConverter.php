<?php

namespace App\Forum\Legacy;

use App\Forum\ForumHtml;
use App\Forum\Smileys;
use App\Import\Legacy\LegacyText;
use Closure;

/**
 * Converts a legacy forum post body (formatting codes of community/funktionen/formatierungscodes.php)
 * into filtered HTML. The decoded text is escaped first; codes are then recognised as tokens on the
 * escaped text and built into a tree (crossing rules in close()), which is written as balanced HTML
 * without blocks inside paragraphs or inline elements, so user text never becomes markup.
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

    /** Output version; bump on any change of the generated HTML so the import re-converts unchanged posts. */
    public const VERSION = 2;

    private static ?string $pattern = null;

    /**
     * Element nodes under construction, innermost last:
     * ['e', key, opening HTML, closing HTML, is block, children].
     *
     * @var list<array{0: string, 1: string, 2: string, 3: string, 4: bool, 5: list<array<int, mixed>>}>
     */
    private array $stack = [];

    /**
     * Top-level nodes: ['t', html], ['br'], ['p'] (paragraph break, top level only), ['hr'] or an element node.
     *
     * @var list<array<int, mixed>>
     */
    private array $root = [];

    /** @var array<string, int> block elements closed by a crossing closer: their own closer is consumed */
    private array $consumed = [];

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
            $this->closeInnermost();
        }

        return self::document(self::flatten($this->root));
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
                    $this->add(['p']);
                } else {
                    for ($i = 0; $i < $count; $i++) {
                        $this->add(['br']);
                    }
                }
                break;
            case 'open':
                $key = self::OPEN[strtolower($code)];
                [$open, $close, $block] = self::ELEMENTS[$key];
                $this->open($key, $open, $close, $block);
                break;
            case 'close':
                $this->close(self::CLOSE[strtolower($code)], $code);
                break;
            case 'br':
                $this->add(['br']);
                break;
            case 'hr':
                $this->add(['hr']);
                break;
            case 'link':
                $href = $this->linkTarget($group('href'));
                $href === null
                    ? $this->open('link', '', '', false)
                    : $this->open('link', '<a href="'.self::escape($href).'">', '</a>', false);
                break;
            case 'colour':
            case 'font':
            case 'email':
                $this->open($type, '', '', false);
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
        $this->inline(self::smileys($escaped));
    }

    /** Adds an inline HTML fragment (escaped text, image or complete link). */
    private function inline(string $html): void
    {
        $this->add(['t', $html]);
    }

    /**
     * @param  array<int, mixed>  $node
     */
    private function add(array $node): void
    {
        if ($this->stack === []) {
            $this->root[] = $node;
        } else {
            $this->stack[array_key_last($this->stack)][5][] = $node;
        }
    }

    private function open(string $key, string $open, string $close, bool $block): void
    {
        $this->stack[] = ['e', $key, $open, $close, $block, []];
    }

    /** @return array{0: string, 1: string, 2: string, 3: string, 4: bool, 5: list<array<int, mixed>>} */
    private function closeInnermost(): array
    {
        $node = array_pop($this->stack);
        $this->add($node);

        return $node;
    }

    /**
     * Closes the innermost open element with this key. Elements opened inside it (crossed
     * nesting) are closed first; inline ones are re-opened afterwards so their own closers
     * still match, block ones stay closed and their later closer is consumed. A closer
     * without any open element stays as text, except {.zt}: the legacy display turned it
     * into a stray </cite>, which browsers ignore.
     */
    private function close(string $key, string $code): void
    {
        for ($i = count($this->stack) - 1; $i >= 0; $i--) {
            if ($this->stack[$i][1] !== $key) {
                continue;
            }

            $reopen = [];

            while (count($this->stack) > $i + 1) {
                $inner = $this->closeInnermost();

                if ($inner[4]) {
                    $this->consumed[$inner[1]] = ($this->consumed[$inner[1]] ?? 0) + 1;
                } else {
                    $reopen[] = $inner;
                }
            }

            $this->closeInnermost();

            foreach (array_reverse($reopen) as $inner) {
                $this->open($inner[1], $inner[2], $inner[3], false);
            }

            return;
        }

        if (($this->consumed[$key] ?? 0) > 0) {
            $this->consumed[$key]--;

            return;
        }

        if (strtolower($code) === '{.zt}') {
            return;
        }

        $this->text($code);
    }

    /**
     * Normalises the tree for output: empty elements are dropped, and an inline element never
     * contains a block. Its block children are moved out of it and get their inline content
     * wrapped in a copy of the element instead (like the HTML5 parser's formatting re-opening).
     *
     * @param  list<array<int, mixed>>  $nodes
     * @return list<array<int, mixed>>
     */
    private static function flatten(array $nodes): array
    {
        $out = [];

        foreach ($nodes as $node) {
            if ($node[0] !== 'e') {
                $out[] = $node;

                continue;
            }

            $children = self::flatten($node[5]);

            if (self::isBlank($children)) {
                if (! $node[4]) {
                    array_push($out, ...$children);
                }

                continue;
            }

            if ($node[4]) {
                $node[5] = $children;
                $out[] = $node;

                continue;
            }

            foreach (self::runs($children) as [$isBlock, $items]) {
                if ($isBlock) {
                    foreach ($items as $item) {
                        $out[] = self::wrapInline($item, $node);
                    }
                } elseif (! self::isBlank($items)) {
                    $node[5] = $items;
                    $out[] = $node;
                } else {
                    array_push($out, ...$items);
                }
            }
        }

        return $out;
    }

    /**
     * Wraps the inline content of a block item in a copy of an inline element.
     *
     * @param  array<int, mixed>  $block
     * @param  array<int, mixed>  $inline
     * @return array<int, mixed>
     */
    private static function wrapInline(array $block, array $inline): array
    {
        if ($block[0] !== 'e') {
            return $block;
        }

        $children = [];

        foreach (self::runs($block[5]) as [$isBlock, $items]) {
            if ($isBlock) {
                foreach ($items as $item) {
                    $children[] = self::wrapInline($item, $inline);
                }
            } elseif (self::isBlank($items)) {
                array_push($children, ...$items);
            } else {
                $inline[5] = $items;
                $children[] = $inline;
            }
        }

        $block[5] = $children;

        return $block;
    }

    /**
     * Splits items into consecutive runs of block and inline items.
     *
     * @param  list<array<int, mixed>>  $items
     * @return list<array{0: bool, 1: list<array<int, mixed>>}>
     */
    private static function runs(array $items): array
    {
        $runs = [];

        foreach ($items as $item) {
            $isBlock = self::isBlock($item);
            $last = array_key_last($runs);

            if ($last !== null && $runs[$last][0] === $isBlock) {
                $runs[$last][1][] = $item;
            } else {
                $runs[] = [$isBlock, [$item]];
            }
        }

        return $runs;
    }

    /**
     * @param  array<int, mixed>  $item
     */
    private static function isBlock(array $item): bool
    {
        return $item[0] === 'p' || $item[0] === 'hr' || ($item[0] === 'e' && $item[4] === true);
    }

    /**
     * True when the items show nothing: only whitespace text (no line breaks, images or elements).
     *
     * @param  list<array<int, mixed>>  $items
     */
    private static function isBlank(array $items): bool
    {
        foreach ($items as $item) {
            if ($item[0] !== 't' || trim((string) $item[1]) !== '') {
                return false;
            }
        }

        return true;
    }

    /**
     * Top level: runs of inline items become paragraphs (without leading or trailing breaks),
     * blocks stand between them.
     *
     * @param  list<array<int, mixed>>  $items
     */
    private static function document(array $items): string
    {
        $html = '';

        foreach (self::runs($items) as [$isBlock, $run]) {
            if ($isBlock) {
                $html .= self::serialize($run);

                continue;
            }

            while ($run !== [] && self::isEdge($run[0])) {
                array_shift($run);
            }

            while ($run !== [] && self::isEdge($run[array_key_last($run)])) {
                array_pop($run);
            }

            if ($run !== []) {
                $html .= '<p>'.self::serialize($run).'</p>';
            }
        }

        return $html;
    }

    /**
     * @param  array<int, mixed>  $item
     */
    private static function isEdge(array $item): bool
    {
        return $item[0] === 'br' || ($item[0] === 't' && trim((string) $item[1]) === '');
    }

    /**
     * @param  list<array<int, mixed>>  $items
     */
    private static function serialize(array $items): string
    {
        $html = '';

        foreach ($items as $item) {
            $html .= match ($item[0]) {
                't' => $item[1],
                'br' => '<br>',
                'hr' => '<hr>',
                'p' => '',
                default => $item[2].self::serialize($item[5]).$item[3],
            };
        }

        return $html;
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
