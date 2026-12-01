<?php

namespace App\Filament\Resources\ArticleSeries;

use App\Filament\Resources\ArticleSeries\Pages\CreateArticleSeries;
use App\Filament\Resources\ArticleSeries\Pages\EditArticleSeries;
use App\Filament\Resources\ArticleSeries\Pages\ListArticleSeries;
use App\Filament\Resources\ArticleSeries\Schemas\ArticleSeriesForm;
use App\Filament\Resources\ArticleSeries\Tables\ArticleSeriesTable;
use App\Models\ArticleSeries;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class ArticleSeriesResource extends Resource
{
    protected static ?string $model = ArticleSeries::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQueueList;

    protected static string|UnitEnum|null $navigationGroup = 'Magazin';

    protected static ?int $navigationSort = 20;

    protected static ?string $modelLabel = 'Artikelserie';

    protected static ?string $pluralModelLabel = 'Artikelserien';

    protected static ?string $recordTitleAttribute = 'title';

    public static function form(Schema $schema): Schema
    {
        return ArticleSeriesForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ArticleSeriesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListArticleSeries::route('/'),
            'create' => CreateArticleSeries::route('/create'),
            'edit' => EditArticleSeries::route('/{record}/edit'),
        ];
    }
}
