<?php

namespace App\Filament\Resources\Characters\Tables;

use App\Filament\Actions\PublicationActions;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class CharactersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->label('Name')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('actor_name')
                    ->label('Darsteller')
                    ->searchable(),
                TextColumn::make('series.short_title')
                    ->label('Serien')
                    ->badge(),
                PublicationActions::statusColumn(),
                TextColumn::make('updated_at')
                    ->label('Geändert')
                    ->dateTime('d.m.Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('series')
                    ->label('Serie')
                    ->relationship('series', 'title')
                    ->multiple()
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
