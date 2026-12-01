<?php

namespace App\Support;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer as SymfonyHtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerAction;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Shared allowlist for all stored rich text (editor input and imports):
 * paragraphs, h2–h4, lists, links (http/https/mailto/relative), bold/italic,
 * blockquotes, line breaks and images from our own media URLs or relative paths.
 * Elements outside the list are unwrapped (text kept); scripts and other
 * active content are removed together with their content.
 */
class HtmlSanitizer
{
    private const TEXT_ELEMENTS = ['p', 'h2', 'h3', 'h4', 'ul', 'ol', 'li', 'strong', 'b', 'em', 'i', 'blockquote', 'br'];

    private const DROPPED_ELEMENTS = [
        'script', 'style', 'template', 'noscript', 'iframe', 'frame', 'frameset', 'object', 'embed',
        'applet', 'svg', 'math', 'form', 'input', 'textarea', 'select', 'button', 'head', 'title', 'meta', 'link', 'base',
    ];

    private static ?SymfonyHtmlSanitizer $sanitizer = null;

    private static ?string $configKey = null;

    public static function clean(string $html): string
    {
        return self::sanitizer()->sanitize($html);
    }

    /**
     * Hosts images may be loaded from: the application itself and the media library disk.
     *
     * @return list<string>
     */
    public static function mediaHosts(): array
    {
        $disk = config('media-library.disk_name');

        return collect([config('app.url'), config("filesystems.disks.{$disk}.url")])
            ->map(fn (mixed $url) => is_string($url) ? parse_url($url, PHP_URL_HOST) : null)
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    private static function sanitizer(): SymfonyHtmlSanitizer
    {
        $hosts = self::mediaHosts();
        $key = implode(',', $hosts);

        if (self::$sanitizer === null || self::$configKey !== $key) {
            self::$sanitizer = new SymfonyHtmlSanitizer(self::config($hosts));
            self::$configKey = $key;
        }

        return self::$sanitizer;
    }

    /**
     * @param  list<string>  $mediaHosts
     */
    private static function config(array $mediaHosts): HtmlSanitizerConfig
    {
        $config = (new HtmlSanitizerConfig)
            ->defaultAction(HtmlSanitizerAction::Block)
            ->withMaxInputLength(-1)
            ->allowLinkSchemes(['http', 'https', 'mailto'])
            ->allowRelativeLinks()
            ->allowMediaSchemes(['http', 'https'])
            ->allowMediaHosts($mediaHosts)
            ->allowRelativeMedias()
            ->allowElement('a', ['href'])
            // data-id lets the Filament editor re-identify its own attachments.
            ->allowElement('img', ['src', 'alt', 'data-id']);

        foreach (self::TEXT_ELEMENTS as $element) {
            $config = $config->allowElement($element);
        }

        foreach (self::DROPPED_ELEMENTS as $element) {
            $config = $config->dropElement($element);
        }

        return $config;
    }
}
