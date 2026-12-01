<?php

namespace App\Filament\Resources\ArticleSeries\Schemas;

use App\Filament\Schemas\RichText;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class ArticleSeriesForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('title')
                    ->label('Titel')
                    ->required()
                    ->maxLength(255)
                    ->columnSpanFull(),
                RichText::make('description')
                    ->label('Beschreibung')
                    ->columnSpanFull(),
            ]);
    }
}
