<?php

namespace App\Filament\Resources\ArchivePages\Schemas;

use App\Filament\Schemas\MediaTab;
use App\Filament\Schemas\RichText;
use App\Models\ArchivePage;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;

class ArchivePageForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Tabs::make('Archivseite')
                    ->columnSpanFull()
                    ->tabs([
                        Tab::make('Inhalt')
                            ->columns(2)
                            ->schema([
                                Select::make('archive_section_id')
                                    ->label('Bereich')
                                    ->relationship('section', 'title')
                                    ->required()
                                    ->preload()
                                    ->searchable(),
                                TextInput::make('sort')
                                    ->label('Sortierung')
                                    ->required()
                                    ->integer()
                                    ->minValue(0)
                                    ->default(0),
                                TextInput::make('title')
                                    ->label('Titel')
                                    ->required()
                                    ->maxLength(255)
                                    ->columnSpanFull(),
                                RichText::make('body')
                                    ->label('Text')
                                    ->columnSpanFull(),
                            ]),
                        MediaTab::make(ArchivePage::class),
                        Tab::make('Anhänge')
                            ->schema([
                                SpatieMediaLibraryFileUpload::make('attachments')
                                    ->label('Dateien')
                                    ->collection('attachments')
                                    ->acceptedFileTypes(ArchivePage::ATTACHMENT_MIME_TYPES)
                                    ->multiple()
                                    ->reorderable()
                                    ->downloadable(),
                            ]),
                    ]),
            ]);
    }
}
