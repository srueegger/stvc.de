<?php

namespace App\Forum;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer as SymfonyHtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerAction;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Allowlist for all stored forum post HTML (new posts and imported legacy posts).
 * Independent of App\Support\HtmlSanitizer. Unknown elements are unwrapped (text kept),
 * active content is removed together with its content. Emojis are plain Unicode text
 * and pass unchanged.
 */
class ForumHtml
{
    /** Only relative images below this prefix (smiley graphics of converted legacy posts) are kept. */
    public const LOCAL_IMAGE_PREFIX = '/images/forum/';

    private const TEXT_ELEMENTS = [
        'p', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'del', 'ul', 'ol', 'li',
        'blockquote', 'code', 'pre', 'hr', 'details', 'summary',
    ];

    private const DROPPED_ELEMENTS = [
        'script', 'style', 'template', 'noscript', 'iframe', 'frame', 'frameset', 'object', 'embed',
        'applet', 'svg', 'math', 'form', 'input', 'textarea', 'select', 'button', 'head', 'title', 'meta', 'link', 'base',
    ];

    private static ?SymfonyHtmlSanitizer $sanitizer = null;

    public static function clean(string $html): string
    {
        $clean = (self::$sanitizer ??= new SymfonyHtmlSanitizer(self::config()))->sanitize($html);

        return self::removeForeignImages($clean);
    }

    /**
     * The sanitizer cannot restrict relative media by path, so this runs on its well-formed
     * output: an img stays only with an https src or a relative src under LOCAL_IMAGE_PREFIX.
     */
    private static function removeForeignImages(string $html): string
    {
        return preg_replace_callback('/<img\b[^>]*>/i', function (array $match): string {
            if (! preg_match('/\ssrc="([^"]*)"/i', $match[0], $src)) {
                return '';
            }

            $url = html_entity_decode($src[1], ENT_QUOTES | ENT_HTML5);

            return self::isAllowedImageUrl($url) ? $match[0] : '';
        }, $html) ?? '';
    }

    private static function isAllowedImageUrl(string $url): bool
    {
        if (preg_match('#^https://[^/\s]#i', $url)) {
            return true;
        }

        return str_starts_with($url, self::LOCAL_IMAGE_PREFIX)
            && ! str_contains($url, '..')
            && ! str_contains($url, '\\')
            && ! str_contains(strtolower($url), '%2e');
    }

    private static function config(): HtmlSanitizerConfig
    {
        $config = (new HtmlSanitizerConfig)
            ->defaultAction(HtmlSanitizerAction::Block)
            ->withMaxInputLength(-1)
            ->allowLinkSchemes(['http', 'https', 'mailto'])
            ->allowRelativeLinks()
            ->allowMediaSchemes(['https'])
            ->allowRelativeMedias()
            ->allowElement('a', ['href'])
            ->allowElement('img', ['src', 'alt'])
            ->forceAttribute('a', 'rel', 'nofollow ugc noopener')
            ->forceAttribute('img', 'loading', 'lazy')
            ->forceAttribute('img', 'referrerpolicy', 'no-referrer');

        foreach (self::TEXT_ELEMENTS as $element) {
            $config = $config->allowElement($element);
        }

        foreach (self::DROPPED_ELEMENTS as $element) {
            $config = $config->dropElement($element);
        }

        return $config;
    }
}
