<?php

namespace App\Filament\Resources\Members\Tables;

use App\Filament\Resources\Members\MemberActions;
use App\Filament\Resources\Members\MemberStatus;
use App\Models\User;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class MembersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('roles'))
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->label('Nickname')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('email')
                    ->label('E-Mail')
                    ->searchable()
                    ->placeholder('–')
                    ->toggleable(),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->state(fn (User $record): string => MemberStatus::of($record)->label())
                    ->color(fn (User $record): string => MemberStatus::of($record)->color()),
                TextColumn::make('last_login_at')
                    ->label('Letzter Login')
                    ->dateTime('d.m.Y H:i')
                    ->sortable()
                    ->placeholder('–'),
                TextColumn::make('rank')
                    ->label('Rang')
                    ->placeholder('–')
                    ->sortable(),
                TextColumn::make('character_points')
                    ->label('Charakterpunkte')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('roles.name')
                    ->label('Rollen')
                    ->badge(),
                TextColumn::make('pending_roles')
                    ->label('Vorgemerkte Rollen')
                    ->badge()
                    ->color('warning'),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->options(MemberStatus::options())
                    ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null)
                        ? MemberStatus::from($data['value'])->scope($query)
                        : $query),
                Filter::make('has_pending_roles')
                    ->label('Hat vorgemerkte Rollen')
                    ->query(fn (Builder $query): Builder => $query->whereNotNull('pending_roles')->whereJsonLength('pending_roles', '>', 0)),
            ])
            ->recordActions([
                EditAction::make(),
                ActionGroup::make(MemberActions::all()),
            ]);
    }
}
