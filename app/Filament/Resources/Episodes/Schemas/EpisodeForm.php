<?php

namespace App\Filament\Resources\Episodes\Schemas;

use App\Filament\Schemas\MediaTab;
use App\Models\Episode;
use App\Models\Season;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rule;

class EpisodeForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Tabs::make('Episode')
                    ->columnSpanFull()
                    ->tabs([
                        self::basicsTab(),
                        self::reviewTab(),
                        self::crewTab(),
                        MediaTab::make(Episode::class),
                    ]),
            ]);
    }

    private static function basicsTab(): Tab
    {
        return Tab::make('Grunddaten')
            ->columns(2)
            ->schema([
                Select::make('series_id')
                    ->label('Serie')
                    ->relationship('series', 'title')
                    ->required()
                    ->preload()
                    ->searchable()
                    ->live()
                    ->afterStateUpdated(fn (Set $set) => $set('season_id', null)),
                Select::make('season_id')
                    ->label('Staffel')
                    ->options(fn (Get $get): array => self::seasonOptions($get('series_id')))
                    ->disabled(fn (Get $get): bool => blank($get('series_id')))
                    ->rule(fn (Get $get) => Rule::exists('seasons', 'id')->where('series_id', $get('series_id'))),
                TextInput::make('number_in_season')
                    ->label('Nr. in der Staffel')
                    ->integer()
                    ->minValue(0),
                TextInput::make('number_overall')
                    ->label('Nr. gesamt')
                    ->required()
                    ->integer()
                    ->minValue(0),
                TextInput::make('title')
                    ->label('Titel')
                    ->required()
                    ->maxLength(255),
                TextInput::make('original_title')
                    ->label('Originaltitel')
                    ->maxLength(255),
                DatePicker::make('aired_de')
                    ->label('Erstausstrahlung DE'),
                DatePicker::make('aired_us')
                    ->label('Erstausstrahlung US'),
            ]);
    }

    private static function reviewTab(): Tab
    {
        return Tab::make('Review')
            ->schema([
                Textarea::make('synopsis')
                    ->label('Kurzinhalt')
                    ->rows(4),
                RichEditor::make('content')
                    ->label('Inhalt'),
                RichEditor::make('critique')
                    ->label('Kritik'),
                RichEditor::make('verdict')
                    ->label('Fazit'),
                TextInput::make('rating')
                    ->label('Note')
                    ->helperText('0 bis 10 in Schritten von 0,5')
                    ->numeric()
                    ->minValue(0)
                    ->maxValue(10)
                    ->step(0.5)
                    ->rule('multiple_of:0.5'),
            ]);
    }

    private static function crewTab(): Tab
    {
        return Tab::make('Stab')
            ->columns(2)
            ->schema([
                TextInput::make('director')
                    ->label('Regie')
                    ->maxLength(255),
                TextInput::make('story_by')
                    ->label('Story')
                    ->maxLength(255),
                TextInput::make('written_by')
                    ->label('Drehbuch')
                    ->maxLength(255),
                Textarea::make('guest_stars')
                    ->label('Gaststars')
                    ->rows(4)
                    ->columnSpanFull(),
            ]);
    }

    /**
     * @return array<int, string>
     */
    private static function seasonOptions(mixed $seriesId): array
    {
        if (blank($seriesId)) {
            return [];
        }

        return Season::query()
            ->where('series_id', $seriesId)
            ->orderBy('number')
            ->get()
            ->mapWithKeys(fn (Season $season) => [
                $season->id => filled($season->title)
                    ? "Staffel {$season->number}: {$season->title}"
                    : "Staffel {$season->number}",
            ])
            ->all();
    }
}
