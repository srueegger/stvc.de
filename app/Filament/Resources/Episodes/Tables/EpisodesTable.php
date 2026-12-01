<?php

namespace App\Filament\Resources\Episodes\Tables;

use App\Filament\Actions\PublicationActions;
use App\Models\Season;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class EpisodesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('updated_at', 'desc')
            ->columns([
                TextColumn::make('series.short_title')
                    ->label('Serie')
                    ->tooltip(fn ($record) => $record->series?->title),
                TextColumn::make('season.number')
                    ->label('Staffel'),
                TextColumn::make('number_in_season')
                    ->label('Nr.'),
                TextColumn::make('number_overall')
                    ->label('Gesamt')
                    ->sortable(),
                TextColumn::make('title')
                    ->label('Titel')
                    ->searchable()
                    ->sortable(),
                PublicationActions::statusColumn(),
                TextColumn::make('rating')
                    ->label('Note')
                    ->sortable(),
                TextColumn::make('aired_de')
                    ->label('Erstausstrahlung DE')
                    ->date('d.m.Y')
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('creator.name')
                    ->label('Erstellt von')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->label('Geändert')
                    ->dateTime('d.m.Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('series_id')
                    ->label('Serie')
                    ->relationship('series', 'title')
                    ->searchable()
                    ->preload(),
                SelectFilter::make('season_id')
                    ->label('Staffel')
                    ->relationship('season', 'number', fn ($query) => $query->with('series')->orderBy('series_id')->orderBy('number'))
                    ->getOptionLabelFromRecordUsing(fn (Season $record): string => "{$record->series->title} – Staffel {$record->number}")
                    ->searchable()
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
