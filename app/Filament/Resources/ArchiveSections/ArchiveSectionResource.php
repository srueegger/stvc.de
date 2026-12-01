<?php

namespace App\Filament\Resources\ArchiveSections;

use App\Filament\Resources\ArchiveSections\Pages\CreateArchiveSection;
use App\Filament\Resources\ArchiveSections\Pages\EditArchiveSection;
use App\Filament\Resources\ArchiveSections\Pages\ListArchiveSections;
use App\Filament\Resources\ArchiveSections\Schemas\ArchiveSectionForm;
use App\Filament\Resources\ArchiveSections\Tables\ArchiveSectionsTable;
use App\Models\ArchiveSection;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class ArchiveSectionResource extends Resource
{
    protected static ?string $model = ArchiveSection::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFolder;

    protected static string|UnitEnum|null $navigationGroup = 'Archiv';

    protected static ?int $navigationSort = 10;

    protected static ?string $modelLabel = 'Archivbereich';

    protected static ?string $pluralModelLabel = 'Archivbereiche';

    protected static ?string $recordTitleAttribute = 'title';

    public static function form(Schema $schema): Schema
    {
        return ArchiveSectionForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ArchiveSectionsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListArchiveSections::route('/'),
            'create' => CreateArchiveSection::route('/create'),
            'edit' => EditArchiveSection::route('/{record}/edit'),
        ];
    }
}
