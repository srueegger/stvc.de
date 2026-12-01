<?php

namespace App\Filament\Resources\Characters\Schemas;

use App\Filament\Schemas\MediaTab;
use App\Models\Character;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;

class CharacterForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Tabs::make('Charakter')
                    ->columnSpanFull()
                    ->tabs([
                        Tab::make('Grunddaten')
                            ->columns(2)
                            ->schema([
                                TextInput::make('name')
                                    ->label('Name')
                                    ->required()
                                    ->maxLength(255),
                                TextInput::make('actor_name')
                                    ->label('Darsteller')
                                    ->maxLength(255),
                                Select::make('series')
                                    ->label('Serien')
                                    ->relationship('series', 'title')
                                    ->multiple()
                                    ->preload(),
                                TextInput::make('rank')
                                    ->label('Rang')
                                    ->maxLength(255),
                                TextInput::make('sort')
                                    ->label('Sortierung')
                                    ->required()
                                    ->integer()
                                    ->minValue(0)
                                    ->default(0),
                                Textarea::make('summary')
                                    ->label('Kurzbeschreibung')
                                    ->rows(3)
                                    ->columnSpanFull(),
                            ]),
                        Tab::make('Biografien')
                            ->schema([
                                RichEditor::make('biography_character')
                                    ->label('Biografie des Charakters'),
                                RichEditor::make('biography_actor')
                                    ->label('Biografie des Darstellers'),
                            ]),
                        Tab::make('Lebensdaten')
                            ->columns(2)
                            ->schema([
                                TextInput::make('birth_date_text')
                                    ->label('Geburtsdatum (Charakter)')
                                    ->helperText('Freitext, z. B. Sternzeit oder Jahr')
                                    ->maxLength(255),
                                TextInput::make('birth_place')
                                    ->label('Geburtsort (Charakter)')
                                    ->maxLength(255),
                                DatePicker::make('actor_birth_date')
                                    ->label('Geburtsdatum (Darsteller)'),
                                TextInput::make('actor_birth_place')
                                    ->label('Geburtsort (Darsteller)')
                                    ->maxLength(255),
                            ]),
                        MediaTab::make(Character::class),
                    ]),
            ]);
    }
}
