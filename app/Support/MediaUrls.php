<?php

namespace App\Support;

use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Image URLs for the frontend. Conversions are only used once they exist
 * (GIFs have none, queued ones may still be pending); otherwise the original.
 */
final class MediaUrls
{
    /** Conversion name => rendered width, see HasStvcMedia::registerMediaConversions(). */
    private const WIDTHS = ['thumb' => 320, 'card' => 640, 'hero' => 1600];

    public static function src(Media $media, string $conversion = 'card'): string
    {
        return $media->hasGeneratedConversion($conversion)
            ? $media->getUrl($conversion)
            : $media->getUrl();
    }

    /**
     * The original file (e.g. for links to the full-size image).
     */
    public static function original(Media $media): string
    {
        return $media->getUrl();
    }

    /**
     * "url 320w, url 640w, url 1600w" for the generated conversions; none → null.
     */
    public static function srcset(Media $media): ?string
    {
        $candidates = [];

        foreach (self::WIDTHS as $conversion => $width) {
            if ($media->hasGeneratedConversion($conversion)) {
                $candidates[] = $media->getUrl($conversion)." {$width}w";
            }
        }

        return $candidates === [] ? null : implode(', ', $candidates);
    }

    /**
     * The caption (custom property) if filled, else the given fallback (usually the title).
     */
    public static function alt(Media $media, string $fallback): string
    {
        $caption = $media->getCustomProperty('caption');

        return is_string($caption) && trim($caption) !== '' ? trim($caption) : $fallback;
    }
}
