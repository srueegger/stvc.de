<?php

namespace App\View;

use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Human readable file type of a downloadable attachment.
 */
final class AttachmentType
{
    public static function label(Media $media): string
    {
        return match ($media->mime_type) {
            'application/pdf' => 'PDF-Dokument',
            'application/msword' => 'Word-Dokument (DOC)',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'Word-Dokument (DOCX)',
            'application/zip', 'application/x-zip-compressed' => 'ZIP-Archiv',
            default => ($ext = strtoupper(pathinfo($media->file_name, PATHINFO_EXTENSION))) !== '' ? $ext.'-Datei' : 'Datei',
        };
    }
}
