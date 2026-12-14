<?php

namespace App\Filament\Resources\Members\RelationManagers;

use App\Models\PointTransaction;
use App\Models\User;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** Point bookings of a member, read-only and for admins only (written by App\Points\Points). */
class PointTransactionsRelationManager extends RelationManager
{
    protected static string $relationship = 'pointTransactions';

    protected static ?string $title = 'Punktebuchungen';

    protected static ?string $modelLabel = 'Buchung';

    protected static ?string $pluralModelLabel = 'Buchungen';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->hasRole('admin');
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('note')
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')
                    ->label('Datum')
                    ->dateTime('d.m.Y H:i')
                    ->sortable(),
                TextColumn::make('reason')
                    ->label('Grund')
                    ->formatStateUsing(fn ($state): string => $state->label()),
                TextColumn::make('amount')
                    ->label('Betrag')
                    ->numeric()
                    ->sortable(),
                IconColumn::make('happy_hour')
                    ->label('Happy Hour')
                    ->boolean(),
                TextColumn::make('subject')
                    ->label('Bezug')
                    ->state(fn (PointTransaction $record): ?string => $record->subject_type === null
                        ? null
                        : class_basename((string) (Model::getActualClassNameForMorph($record->subject_type))).' #'.$record->subject_id)
                    ->placeholder('–'),
                TextColumn::make('by')
                    ->label('Von')
                    ->state(fn (PointTransaction $record): ?string => $record->by?->name)
                    ->placeholder('–'),
                TextColumn::make('note')
                    ->label('Notiz')
                    ->wrap()
                    ->placeholder('–'),
            ]);
    }
}
