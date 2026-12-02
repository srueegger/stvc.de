<?php

namespace App\Filament\Resources\Comments\Tables;

use App\Models\Comment;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

/**
 * Moderation list: comments are never created here and their text is never
 * edited; only visibility (is_hidden) and soft deletion change.
 */
class CommentsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->with(['commentable', 'user'])
                ->withoutGlobalScopes([SoftDeletingScope::class]))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('commentable_title')
                    ->label('Zu')
                    ->state(fn (Comment $record): ?string => $record->commentable?->getAttribute('title') ?? $record->commentable?->getAttribute('name'))
                    ->description(fn (Comment $record): string => class_basename($record->commentable_type)),
                TextColumn::make('author')
                    ->label('Verfasser')
                    ->state(fn (Comment $record): ?string => $record->user->name ?? $record->legacy_nickname),
                TextColumn::make('body')
                    ->label('Kommentar')
                    ->limit(120)
                    ->wrap()
                    ->searchable(),
                IconColumn::make('is_imported')
                    ->label('Importiert')
                    ->boolean(),
                ToggleColumn::make('is_hidden')
                    ->label('Ausgeblendet'),
                TextColumn::make('created_at')
                    ->label('Datum')
                    ->dateTime('d.m.Y H:i')
                    ->sortable(),
            ])
            ->filters([
                TernaryFilter::make('is_imported')->label('Importiert'),
                TernaryFilter::make('is_hidden')->label('Ausgeblendet'),
                TrashedFilter::make(),
            ])
            ->recordActions([
                DeleteAction::make(),
                RestoreAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                ]),
            ]);
    }
}
