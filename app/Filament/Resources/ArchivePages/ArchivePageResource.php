<?php

namespace App\Filament\Resources\ArchivePages;

use App\Filament\Resources\ArchivePages\Pages\CreateArchivePage;
use App\Filament\Resources\ArchivePages\Pages\EditArchivePage;
use App\Filament\Resources\ArchivePages\Pages\ListArchivePages;
use App\Filament\Resources\ArchivePages\Schemas\ArchivePageForm;
use App\Filament\Resources\ArchivePages\Tables\ArchivePagesTable;
use App\Models\ArchivePage;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class ArchivePageResource extends Resource
{
    protected static ?string $model = ArchivePage::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static string|UnitEnum|null $navigationGroup = 'Archiv';

    protected static ?int $navigationSort = 20;

    protected static ?string $modelLabel = 'Archivseite';

    protected static ?string $pluralModelLabel = 'Archivseiten';

    protected static ?string $recordTitleAttribute = 'title';

    public static function form(Schema $schema): Schema
    {
        return ArchivePageForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ArchivePagesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListArchivePages::route('/'),
            'create' => CreateArchivePage::route('/create'),
            'edit' => EditArchivePage::route('/{record}/edit'),
        ];
    }
}
