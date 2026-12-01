<?php

namespace App\Filament\Resources\Universes\Tables;

use App\Filament\Support\GuardedDelete;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class UniversesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('sort')
            ->columns([
                TextColumn::make('name')
                    ->label('Name')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('slug')
                    ->label('Slug')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('series_count')
                    ->label('Serien')
                    ->counts('series'),
                TextColumn::make('sort')
                    ->label('Sortierung')
                    ->numeric()
                    ->sortable(),
            ])
            ->recordActions([
                EditAction::make(),
                GuardedDelete::action('series'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    GuardedDelete::bulk('series'),
                ]),
            ]);
    }
}
