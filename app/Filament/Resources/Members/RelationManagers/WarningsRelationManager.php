<?php

namespace App\Filament\Resources\Members\RelationManagers;

use App\Models\MemberWarning;
use App\Models\User;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** Warnings of a member, read-only and for admins only (issued in the forum or imported). */
class WarningsRelationManager extends RelationManager
{
    protected static string $relationship = 'warnings';

    protected static ?string $title = 'Verwarnungen';

    protected static ?string $modelLabel = 'Verwarnung';

    protected static ?string $pluralModelLabel = 'Verwarnungen';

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
            ->recordTitleAttribute('reason')
            ->defaultSort('issued_at', 'desc')
            ->columns([
                TextColumn::make('issued_at')
                    ->label('Datum')
                    ->dateTime('d.m.Y H:i')
                    ->sortable(),
                TextColumn::make('level')
                    ->label('Stufe')
                    ->sortable(),
                TextColumn::make('reason')
                    ->label('Grund')
                    ->wrap(),
                IconColumn::make('is_active')
                    ->label('Gültig')
                    ->boolean(),
                TextColumn::make('issuer')
                    ->label('Von')
                    ->state(fn (MemberWarning $record): ?string => $record->issuerLabel())
                    ->placeholder('–'),
                TextColumn::make('post_id')
                    ->label('Beitrag')
                    ->formatStateUsing(fn (int $state): string => '#'.$state)
                    ->url(fn (MemberWarning $record): ?string => $record->post_id === null ? null : '/forum/beitrag/'.$record->post_id, shouldOpenInNewTab: true)
                    ->placeholder('–'),
            ]);
    }
}
