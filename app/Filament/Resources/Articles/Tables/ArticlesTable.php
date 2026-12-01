<?php

namespace App\Filament\Resources\Articles\Tables;

use App\Enums\ArticleType;
use App\Filament\Actions\PublicationActions;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class ArticlesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('published_at', 'desc')
            ->columns([
                TextColumn::make('type')
                    ->label('Typ')
                    ->badge()
                    ->formatStateUsing(fn (ArticleType $state): string => $state->label()),
                TextColumn::make('title')
                    ->label('Titel')
                    ->description(fn ($record): ?string => $record->kicker)
                    ->searchable()
                    ->sortable(),
                PublicationActions::statusColumn(),
                TextColumn::make('authors.name')
                    ->label('Autoren')
                    ->listWithLineBreaks()
                    ->limitList(2),
                TextColumn::make('published_at')
                    ->label('Veröffentlicht')
                    ->dateTime('d.m.Y H:i')
                    ->sortable(),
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
                SelectFilter::make('type')
                    ->label('Typ')
                    ->options(ArticleType::options()),
                PublicationActions::statusFilter(),
                SelectFilter::make('series')
                    ->label('Serie')
                    ->relationship('series', 'title')
                    ->searchable()
                    ->preload(),
                SelectFilter::make('authors')
                    ->label('Autor')
                    ->relationship('authors', 'name')
                    ->searchable()
                    ->preload(),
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
