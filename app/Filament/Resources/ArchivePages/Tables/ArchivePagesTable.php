<?php

namespace App\Filament\Resources\ArchivePages\Tables;

use App\Filament\Actions\PublicationActions;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class ArchivePagesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('updated_at', 'desc')
            ->columns([
                TextColumn::make('section.title')
                    ->label('Bereich')
                    ->sortable(),
                TextColumn::make('title')
                    ->label('Titel')
                    ->searchable()
                    ->sortable(),
                PublicationActions::statusColumn(),
                TextColumn::make('sort')
                    ->label('Sortierung')
                    ->numeric()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('creator.name')
                    ->label('Erstellt von')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->label('Geändert')
                    ->dateTime('d.m.Y H:i')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('archive_section_id')
                    ->label('Bereich')
                    ->relationship('section', 'title')
                    ->preload(),
                PublicationActions::statusFilter(),
            ])
            ->recordActions([
                EditAction::make(),
                ActionGroup::make(PublicationActions::make())
                    ->label('Status')
                    ->icon(Heroicon::OutlinedArrowsRightLeft),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
