<?php

namespace App\Filament\Resources\Redirects\Tables;

use App\Filament\Resources\Redirects\Schemas\RedirectForm;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class RedirectsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('from_path')
            ->columns([
                TextColumn::make('from_path')
                    ->label('Alter Pfad')
                    ->searchable()
                    ->sortable()
                    ->limit(60),
                TextColumn::make('to_url')
                    ->label('Ziel')
                    ->searchable()
                    ->limit(60),
                TextColumn::make('status_code')
                    ->label('Code')
                    ->badge()
                    ->sortable(),
                TextColumn::make('hits')
                    ->label('Aufrufe')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('last_hit_at')
                    ->label('Letzter Aufruf')
                    ->dateTime('d.m.Y H:i')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('status_code')
                    ->label('Statuscode')
                    ->options(RedirectForm::STATUS_CODES),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
