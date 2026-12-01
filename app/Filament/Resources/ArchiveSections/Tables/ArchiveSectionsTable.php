<?php

namespace App\Filament\Resources\ArchiveSections\Tables;

use App\Filament\Support\GuardedDelete;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ArchiveSectionsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('sort')
            ->reorderable('sort')
            ->columns([
                TextColumn::make('title')
                    ->label('Titel')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('pages_count')
                    ->label('Seiten')
                    ->counts('pages'),
                TextColumn::make('sort')
                    ->label('Sortierung')
                    ->numeric()
                    ->sortable(),
            ])
            ->recordActions([
                EditAction::make(),
                GuardedDelete::action('pages'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    GuardedDelete::bulk('pages'),
                ]),
            ]);
    }
}
