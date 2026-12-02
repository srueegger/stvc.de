<?php

namespace App\Import\Legacy;

use Dom\Element;
use Dom\HTMLDocument;
use Dom\Node;
use Dom\XPath;
use RuntimeException;

/**
 * A hand-written page of the old website (PHP/HTML file, mostly ISO-8859-1).
 *
 * Content area: the newer layout's `#inhalt` (without the `h1.abschnittsbezeichnungen`
 * labels), otherwise the table cell with the most own text (old table layout).
 * Layout images, navigation, scripts and e-mail addresses are removed.
 */
class LegacyHtmlPage
{
    public const TITLE_HEADING = 'heading';

    public const TITLE_BREADCRUMB = 'breadcrumb';

    public const TITLE_DOCUMENT = 'document';

    private const NAVIGATION = '#navigationsstatus, #rechtenavigation, #unterteilungennavigation, .navigation, .navigationspunkte, .navigationsgrafik, h1.abschnittsbezeichnungen';

    private const LAYOUT_IMAGE = '~(^|/)graphics/|spacer\.gif|position_[^/]*\.gif~i';

    private const EMAIL = '/[A-Za-z0-9._%+-]+@[A-Za-z0-9-]+(?:\.[A-Za-z0-9-]+)+/';

    private string $title = '';

    private ?string $titleSource = null;

    private string $contentHtml = '';

    private int $removedEmails = 0;

    private function __construct(string $html)
    {
        $document = HTMLDocument::createFromString($html, LIBXML_NOERROR, 'UTF-8');
        $root = $this->contentRoot($document);

        $this->detectTitle($document, $root);

        if ($root !== null) {
            $this->clean($document, $root);
            $this->contentHtml = trim($root->innerHTML);
        }
    }

    /**
     * @throws RuntimeException if the file cannot be read
     */
    public static function fromFile(string $path): self
    {
        $raw = is_file($path) && is_readable($path) ? @file_get_contents($path) : false;

        if ($raw === false) {
            throw new RuntimeException("Datei nicht lesbar: {$path}");
        }

        return self::fromString($raw);
    }

    public static function fromString(string $raw): self
    {
        $html = preg_replace('/<\?(?:php|=)?.*?(?:\?>|\z)/s', '', $raw) ?? $raw;

        if (! mb_check_encoding($html, 'UTF-8')) {
            $html = mb_convert_encoding($html, 'UTF-8', 'Windows-1252');
        }

        return new self($html);
    }

    /**
     * From the content area's <h3>, else the last breadcrumb item ("Sie sind hier …"),
     * else <title> without the site name; empty if none of them exists.
     */
    public function title(): string
    {
        return $this->title;
    }

    /**
     * Where the title came from: heading, breadcrumb, document or null.
     */
    public function titleSource(): ?string
    {
        return $this->titleSource;
    }

    public function contentHtml(): string
    {
        return $this->contentHtml;
    }

    /**
     * Number of e-mail addresses and mailto links removed from the content.
     */
    public function removedEmails(): int
    {
        return $this->removedEmails;
    }

    public function hasText(): bool
    {
        return self::normalize(strip_tags($this->contentHtml)) !== '';
    }

    private function contentRoot(HTMLDocument $document): ?Element
    {
        $inhalt = $document->getElementById('inhalt');

        if ($inhalt !== null) {
            return $inhalt;
        }

        $best = null;
        $bestLength = 0;

        foreach ($document->querySelectorAll('td') as $cell) {
            $length = $this->ownTextLength($cell);

            if ($length > $bestLength) {
                $best = $cell;
                $bestLength = $length;
            }
        }

        return $best ?? $document->body;
    }

    /**
     * Visible characters of a cell without the text of tables nested in it.
     */
    private function ownTextLength(Element $cell): int
    {
        $length = self::visibleLength($cell->textContent);

        foreach ($cell->querySelectorAll('table') as $table) {
            if ($table->parentElement?->closest('td') === $cell) {
                $length -= self::visibleLength($table->textContent);
            }
        }

        return $length;
    }

    private function detectTitle(HTMLDocument $document, ?Element $root): void
    {
        $heading = $root?->querySelector('h3');

        if ($heading !== null && ($text = self::normalize($heading->textContent)) !== '') {
            $heading->remove();
            $this->setTitle($text, self::TITLE_HEADING);

            return;
        }

        if (($crumb = $this->breadcrumbTitle($document)) !== null) {
            $this->setTitle($crumb, self::TITLE_BREADCRUMB);

            return;
        }

        $documentTitle = self::normalize($document->title);
        $documentTitle = (string) preg_replace('/^(?:STVC - )?Star Trek Voyager Center - /i', '', $documentTitle);

        if ($documentTitle !== '') {
            $this->setTitle($documentTitle, self::TITLE_DOCUMENT);
        }
    }

    private function breadcrumbTitle(HTMLDocument $document): ?string
    {
        $best = null;

        foreach ($document->querySelectorAll('p, div, td, span, li') as $element) {
            $text = self::normalize($element->textContent);

            if (preg_match('/Sie (?:sind|befinden sich) hier/i', $text) && ($best === null || strlen($text) < strlen($best))) {
                $best = $text;
            }
        }

        if ($best === null || ! str_contains($best, '>')) {
            return null;
        }

        $last = trim(substr($best, strrpos($best, '>') + 1));
        $last = trim($last, " \"'„“”");

        return $last === '' ? null : $last;
    }

    private function setTitle(string $title, string $source): void
    {
        $this->title = $title;
        $this->titleSource = $source;
    }

    private function clean(HTMLDocument $document, Element $root): void
    {
        foreach ($root->querySelectorAll('script, style, noscript, '.self::NAVIGATION) as $element) {
            $element->remove();
        }

        foreach ($root->querySelectorAll('img') as $image) {
            if (preg_match(self::LAYOUT_IMAGE, (string) $image->getAttribute('src'))) {
                $image->remove();
            }
        }

        $xpath = new XPath($document);

        foreach (iterator_to_array($xpath->query('.//comment()', $root)) as $comment) {
            $comment->remove();
        }

        foreach ($root->querySelectorAll('a[href]') as $link) {
            if (preg_match('/^\s*mailto:/i', (string) $link->getAttribute('href'))) {
                $this->removedEmails++;
                $this->unwrap($link);
            }
        }

        foreach (iterator_to_array($xpath->query('.//text()', $root)) as $text) {
            $count = 0;
            $text->textContent = (string) preg_replace(self::EMAIL, '', $text->textContent, -1, $count);
            $this->removedEmails += $count;
        }

        foreach ($root->querySelectorAll('a, p') as $element) {
            if (self::normalize($element->textContent) === '' && $element->querySelector('img') === null) {
                $element->remove();
            }
        }
    }

    private function unwrap(Element $element): void
    {
        $parent = $element->parentNode;

        if (! $parent instanceof Node) {
            return;
        }

        while ($element->firstChild !== null) {
            $parent->insertBefore($element->firstChild, $element);
        }

        $element->remove();
    }

    private static function normalize(string $text): string
    {
        return trim((string) preg_replace('/[\s\x{00A0}]+/u', ' ', $text));
    }

    private static function visibleLength(string $text): int
    {
        return mb_strlen((string) preg_replace('/[\s\x{00A0}]+/u', '', $text));
    }
}
