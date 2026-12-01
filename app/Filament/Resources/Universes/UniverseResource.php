<?php

namespace App\Filament\Resources\Universes;

use App\Filament\Resources\Universes\Pages\CreateUniverse;
use App\Filament\Resources\Universes\Pages\EditUniverse;
use App\Filament\Resources\Universes\Pages\ListUniverses;
use App\Filament\Resources\Universes\Schemas\UniverseForm;
use App\Filament\Resources\Universes\Tables\UniversesTable;
use App\Models\Universe;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class UniverseResource extends Resource
{
    protected static ?string $model = Universe::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGlobeEuropeAfrica;

    protected static string|UnitEnum|null $navigationGroup = 'Serien';

    protected static ?int $navigationSort = 10;

    protected static ?string $modelLabel = 'Universum';

    protected static ?string $pluralModelLabel = 'Universen';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return UniverseForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return UniversesTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUniverses::route('/'),
            'create' => CreateUniverse::route('/create'),
            'edit' => EditUniverse::route('/{record}/edit'),
        ];
    }
}
