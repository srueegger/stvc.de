<?php

namespace App\Filament\Schemas;

use App\Models\Article;
use Filament\Forms\Components\RichEditor;

/**
 * Rich editor limited to the markup HtmlSanitizer keeps: paragraphs, h2–h4,
 * lists, links, bold/italic, quotes and images. Images are uploaded to the
 * media library disk, so their URLs pass the sanitizer's host check.
 */
class RichText
{
    public const TOOLBAR = [
        ['bold', 'italic', 'link'],
        ['h2', 'h3', 'h4'],
        ['blockquote', 'bulletList', 'orderedList'],
        ['attachFiles'],
        ['undo', 'redo'],
    ];

    public const ATTACHMENTS_DIRECTORY = 'rich-text';

    public static function make(string $name): RichEditor
    {
        return RichEditor::make($name)
            ->toolbarButtons(self::TOOLBAR)
            ->fileAttachmentsDisk(config('media-library.disk_name'))
            ->fileAttachmentsDirectory(self::ATTACHMENTS_DIRECTORY)
            ->fileAttachmentsVisibility('public')
            ->fileAttachmentsAcceptedFileTypes(Article::IMAGE_MIME_TYPES)
            ->fileAttachmentsMaxSize((int) (config('media-library.max_file_size') / 1024));
    }
}
