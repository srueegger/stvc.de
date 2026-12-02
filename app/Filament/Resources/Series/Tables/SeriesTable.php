<?php

namespace App\Filament\Resources\Series\Tables;

use App\Enums\SeriesType;
use App\Filament\Support\GuardedDelete;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class SeriesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')
                    ->label('Titel')
                    ->searchable(),
                TextColumn::make('short_title')
                    ->label('Kürzel')
                    ->searchable(),
                TextColumn::make('universe.name')
                    ->label('Universum'),
                TextColumn::make('type')
                    ->label('Typ')
                    ->badge()
                    ->formatStateUsing(fn (SeriesType $state): string => $state->label()),
                TextColumn::make('year_start')
                    ->label('Start'),
                TextColumn::make('year_end')
                    ->label('Ende'),
                TextColumn::make('episodes_count')
                    ->label('Episoden')
                    ->counts('episodes'),
                TextColumn::make('seasons_count')
                    ->label('Staffeln')
                    ->counts('seasons'),
                IconColumn::make('is_visible')
                    ->label('Sichtbar')
                    ->boolean(),
                TextColumn::make('sort')
                    ->label('Sortierung')
                    ->numeric()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('universe_id')
                    ->label('Universum')
                    ->relationship('universe', 'name'),
            ])
            ->recordActions([
                EditAction::make(),
                GuardedDelete::action('episodes', 'seasons'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    GuardedDelete::bulk('episodes', 'seasons'),
                ]),
            ]);
    }
}
