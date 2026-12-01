<?php

namespace App\Filament\Resources\Authors\Schemas;

use App\Filament\Schemas\MediaTab;
use App\Filament\Schemas\RichText;
use App\Models\Author;
use App\Models\User;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;

class AuthorForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Tabs::make('Autor')
                    ->columnSpanFull()
                    ->tabs([
                        Tab::make('Profil')
                            ->columns(2)
                            ->schema([
                                TextInput::make('name')
                                    ->label('Name')
                                    ->required()
                                    ->maxLength(255),
                                Select::make('user_id')
                                    ->label('Benutzerkonto')
                                    ->relationship('user', 'name')
                                    ->searchable()
                                    ->preload()
                                    ->unique(ignoreRecord: true),
                                Toggle::make('is_public_profile')
                                    ->label('Öffentliches Profil')
                                    ->visible(fn (): bool => self::mayChangeFlags()),
                                Toggle::make('is_anonymized')
                                    ->label('Anonymisiert')
                                    ->helperText('Name wird öffentlich als „Ehemaliges Redaktionsmitglied“ angezeigt.')
                                    ->visible(fn (): bool => self::mayChangeFlags()),
                                RichText::make('bio')
                                    ->label('Biografie')
                                    ->columnSpanFull(),
                            ]),
                        MediaTab::make(Author::class, gallery: false),
                    ]),
            ]);
    }

    private static function mayChangeFlags(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->can('updateProfileFlags', Author::class);
    }
}
