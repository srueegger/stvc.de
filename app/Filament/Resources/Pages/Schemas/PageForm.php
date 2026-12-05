<?php

namespace App\Filament\Resources\Pages\Schemas;

use App\Filament\Schemas\RichText;
use App\Models\Page;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class PageForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                TextInput::make('title')
                    ->label('Titel')
                    ->required()
                    ->maxLength(255),
                TextInput::make('slug')
                    ->label('Adresse')
                    ->helperText('Kleinbuchstaben, Ziffern und Bindestriche; die Seite erscheint unter /adresse.')
                    ->required()
                    ->maxLength(100)
                    ->regex('/^[a-z0-9-]+$/')
                    ->notIn(Page::RESERVED_SLUGS)
                    ->unique(ignoreRecord: true),
                RichText::make('body')
                    ->label('Text')
                    ->columnSpanFull(),
                Toggle::make('is_published')
                    ->label('Veröffentlicht'),
                Toggle::make('show_in_footer')
                    ->label('Im Footer anzeigen'),
                TextInput::make('sort')
                    ->label('Sortierung')
                    ->required()
                    ->integer()
                    ->minValue(0)
                    ->maxValue(65535)
                    ->default(0),
            ]);
    }
}
