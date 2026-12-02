<?php

namespace App\Support;

use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Shared media setup for content models: a single `cover`, optional
 * `gallery` / `attachments` collections and WebP conversions.
 * Models using this trait must implement Spatie\MediaLibrary\HasMedia.
 */
trait HasStvcMedia
{
    use InteractsWithMedia;

    public const IMAGE_MIME_TYPES = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

    public const ATTACHMENT_MIME_TYPES = [
        'application/pdf',
        'application/msword',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/zip',
        'application/x-zip-compressed',
    ];

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('cover')
            ->singleFile()
            ->acceptsMimeTypes(self::IMAGE_MIME_TYPES);

        if ($this->hasGalleryCollection()) {
            $this->addMediaCollection('gallery')
                ->acceptsMimeTypes(self::IMAGE_MIME_TYPES);
        }

        if ($this->hasAttachmentsCollection()) {
            $this->addMediaCollection('attachments')
                ->acceptsMimeTypes(self::ATTACHMENT_MIME_TYPES);
        }
    }

    /**
     * GIFs get no WebP conversions so animations survive; they are shown as original.
     */
    public function registerMediaConversions(?Media $media = null): void
    {
        if ($media?->mime_type === 'image/gif') {
            return;
        }

        foreach (['thumb' => 320, 'card' => 640, 'hero' => 1600] as $name => $width) {
            $this->addMediaConversion($name)
                ->performOnCollections('cover', 'gallery')
                ->fit(Fit::Max, $width, 100000)
                ->format('webp');
        }
    }

    protected function hasGalleryCollection(): bool
    {
        return true;
    }

    protected function hasAttachmentsCollection(): bool
    {
        return false;
    }
}
