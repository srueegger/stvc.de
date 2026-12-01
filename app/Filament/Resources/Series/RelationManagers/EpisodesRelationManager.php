<?php

namespace App\Filament\Resources\Series\RelationManagers;

use App\Filament\Actions\PublicationActions;
use App\Filament\Resources\Episodes\EpisodeResource;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Read-mostly overview of a series' episodes; create/edit open the episode resource.
 */
class EpisodesRelationManager extends RelationManager
{
    protected static string $relationship = 'episodes';

    protected static ?string $relatedResource = EpisodeResource::class;

    protected static ?string $title = 'Episoden';

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('title')
            ->defaultSort('number_overall')
            ->columns([
                TextColumn::make('season.number')
                    ->label('Staffel'),
                TextColumn::make('number_in_season')
                    ->label('Nr.'),
                TextColumn::make('number_overall')
                    ->label('Gesamt')
                    ->sortable(),
                TextColumn::make('title')
                    ->label('Titel')
                    ->searchable(),
                PublicationActions::statusColumn(),
            ])
            ->headerActions([
                CreateAction::make(),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }
}
