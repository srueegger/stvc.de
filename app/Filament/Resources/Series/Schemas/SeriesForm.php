<?php

namespace App\Filament\Resources\Series\Schemas;

use App\Enums\SeriesType;
use App\Filament\Schemas\MediaTab;
use App\Models\Series;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rule;

class SeriesForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Tabs::make('Serie')
                    ->columnSpanFull()
                    ->tabs([
                        Tab::make('Grunddaten')
                            ->columns(2)
                            ->schema([
                                Select::make('universe_id')
                                    ->label('Universum')
                                    ->relationship('universe', 'name')
                                    ->required()
                                    ->preload(),
                                Select::make('type')
                                    ->label('Typ')
                                    ->options(SeriesType::options())
                                    ->rule(Rule::enum(SeriesType::class))
                                    ->default(SeriesType::Series->value)
                                    ->required(),
                                TextInput::make('title')
                                    ->label('Titel')
                                    ->required()
                                    ->maxLength(255),
                                TextInput::make('short_title')
                                    ->label('Kürzel')
                                    ->maxLength(32),
                                TextInput::make('year_start')
                                    ->label('Startjahr')
                                    ->integer()
                                    ->minValue(1900)
                                    ->maxValue(2100),
                                TextInput::make('year_end')
                                    ->label('Endjahr')
                                    ->integer()
                                    ->minValue(1900)
                                    ->maxValue(2100)
                                    ->gte('year_start'),
                                TextInput::make('sort')
                                    ->label('Sortierung')
                                    ->required()
                                    ->integer()
                                    ->minValue(0)
                                    ->default(0),
                                Toggle::make('is_visible')
                                    ->label('Sichtbar')
                                    ->default(true),
                                RichEditor::make('description')
                                    ->label('Beschreibung')
                                    ->columnSpanFull(),
                            ]),
                        MediaTab::make(Series::class),
                    ]),
            ]);
    }
}
