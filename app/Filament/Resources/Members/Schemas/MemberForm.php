<?php

namespace App\Filament\Resources\Members\Schemas;

use App\Members\AdminGuard;
use App\Models\User;
use Closure;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rule;

class MemberForm
{
    /** Roles assignable in the backend. */
    public const ROLES = [
        'mitglied' => 'Mitglied',
        'moderator' => 'Moderator',
        'redakteur' => 'Redakteur',
        'chefredaktion' => 'Chefredaktion',
        'admin' => 'Admin',
    ];

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Nickname')
                    ->disabled()
                    ->dehydrated(false),
                TextInput::make('email')
                    ->label('E-Mail')
                    ->email()
                    ->maxLength(255)
                    ->unique(ignoreRecord: true)
                    ->disabled(fn (?User $record): bool => ! $record?->isLegacyUnclaimed())
                    ->helperText('Nur bei Altkonten änderbar, die noch nicht zurückgeholt sind. Die Adresse bleibt unbestätigt, bis das Konto zurückgeholt ist.')
                    ->dehydrateStateUsing(fn (?string $state): ?string => filled($state) ? mb_strtolower(trim($state)) : null),
                TextEntry::make('points')->label('Punkte')->numeric(),
                TextEntry::make('character_points')->label('Charakterpunkte')->numeric(),
                TextEntry::make('bonus_points')->label('Bonuspunkte')->numeric(),
                TextEntry::make('rank')->label('Rang'),
                Select::make('role_names')
                    ->label('Rollen')
                    ->multiple()
                    ->options(self::ROLES)
                    ->nestedRecursiveRules([Rule::in(array_keys(self::ROLES))])
                    ->rule(fn (?User $record): Closure => self::keepsLastAdmin($record))
                    ->columnSpanFull(),
            ]);
    }

    private static function keepsLastAdmin(?User $record): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($record): void {
            if ($record !== null && AdminGuard::isLastAdmin($record) && ! in_array('admin', (array) $value, true)) {
                $fail('Dem letzten Admin kann die Rolle nicht entzogen werden.');
            }
        };
    }
}
