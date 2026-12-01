<?php

namespace App\Filament\Resources\Authors\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class AuthorsTable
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
                TextColumn::make('user.name')
                    ->label('Benutzerkonto')
                    ->toggleable(),
                IconColumn::make('is_public_profile')
                    ->label('Öffentlich')
                    ->boolean(),
                IconColumn::make('is_anonymized')
                    ->label('Anonymisiert')
                    ->boolean(),
                TextColumn::make('articles_count')
                    ->label('Artikel')
                    ->counts('articles')
                    ->sortable(),
            ])
            ->filters([
                TernaryFilter::make('is_public_profile')->label('Öffentliches Profil'),
                TernaryFilter::make('is_anonymized')->label('Anonymisiert'),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
