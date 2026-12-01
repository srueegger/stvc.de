<?php

namespace App\Filament\Schemas;

use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Schemas\Components\Tabs\Tab;

/**
 * "Bilder" tab for models using HasStvcMedia: cover plus optional gallery.
 */
class MediaTab
{
    /**
     * @param  class-string  $model  a model using HasStvcMedia (provides IMAGE_MIME_TYPES)
     */
    public static function make(string $model, bool $gallery = true): Tab
    {
        $mimeTypes = $model::IMAGE_MIME_TYPES;

        $components = [
            SpatieMediaLibraryFileUpload::make('cover')
                ->label('Titelbild')
                ->collection('cover')
                ->image()
                ->acceptedFileTypes($mimeTypes),
        ];

        if ($gallery) {
            $components[] = SpatieMediaLibraryFileUpload::make('gallery')
                ->label('Galerie')
                ->collection('gallery')
                ->image()
                ->acceptedFileTypes($mimeTypes)
                ->multiple()
                ->reorderable();
        }

        return Tab::make('Bilder')->schema($components);
    }
}
