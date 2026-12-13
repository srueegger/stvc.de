<?php

namespace App\Filament\Resources\Forums\Schemas;

use App\Forum\ForumAccess;
use App\Forum\ForumSlug;
use App\Models\Forum;
use Closure;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class ForumForm
{
    public const ACCESS_LABELS = [
        'all' => 'Alle (auch Gäste)',
        'moderators' => 'Nur Moderation',
        'admins' => 'Nur Administration',
    ];

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('category_id')
                    ->label('Kategorie')
                    ->relationship('category', 'name')
                    ->required()
                    ->native(false),
                TextInput::make('name')
                    ->label('Name')
                    ->required()
                    ->maxLength(255)
                    ->live(onBlur: true)
                    ->afterStateUpdated(function (Get $get, Set $set, ?Forum $record, ?string $state): void {
                        if (blank($get('slug')) && filled($state)) {
                            $set('slug', ForumSlug::for($state, $record?->getKey()));
                        }
                    }),
                TextInput::make('slug')
                    ->label('Slug')
                    ->helperText('Teil der Adresse (/forum/…). Wird beim Eintippen des Namens vorgeschlagen.')
                    ->required()
                    ->maxLength(255)
                    ->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')
                    ->validationMessages(['regex' => 'Nur Kleinbuchstaben, Ziffern und Bindestriche.'])
                    ->rule(fn (?Forum $record): Closure => self::freeSlug($record)),
                Textarea::make('description')
                    ->label('Beschreibung')
                    ->rows(3)
                    ->maxLength(65000)
                    ->columnSpanFull(),
                TextInput::make('points_per_post')
                    ->label('Punkte pro Beitrag')
                    ->required()
                    ->integer()
                    ->minValue(0)
                    ->maxValue(1000)
                    ->default(50),
                Select::make('access')
                    ->label('Zugriff')
                    ->options(self::ACCESS_LABELS)
                    ->in(array_map(fn (ForumAccess $access): string => $access->value, ForumAccess::cases()))
                    ->required()
                    ->default(ForumAccess::All->value)
                    ->native(false),
                Toggle::make('polls_allowed')
                    ->label('Umfragen erlaubt'),
                // Only confirmed assignments: saving confirms whoever is chosen here and keeps
                // the pending legacy assignments (listed below) pending.
                Select::make('moderators')
                    ->label('Moderatoren')
                    ->relationship('confirmedModerators', 'name', fn (Builder $query): Builder => $query->whereNull('anonymized_at'))
                    ->saveRelationshipsUsing(fn (Forum $record, ?array $state) => $record->setConfirmedModerators($state ?? []))
                    ->multiple()
                    ->searchable()
                    ->helperText('Suche nach Nickname; anonymisierte Konten sind ausgenommen. Wer hier steht, moderiert sofort.')
                    ->columnSpanFull(),
                TextEntry::make('pending_moderators')
                    ->label('Vorgemerkt aus dem Altsystem (noch ohne Rechte)')
                    ->state(fn (?Forum $record): string => $record?->pendingModerators()->orderBy('name')->pluck('name')->implode(', ') ?? '')
                    ->helperText('Bestätigen in der Mitgliederverwaltung („Vorgemerkte Rollen bestätigen“), sobald das Konto zurückgeholt ist, oder hier oben als Moderator wählen.')
                    ->visible(fn (?Forum $record): bool => $record?->pendingModerators()->exists() ?? false)
                    ->columnSpanFull(),
            ]);
    }

    private static function freeSlug(?Forum $record): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($record): void {
            if (! is_string($value)) {
                return;
            }

            if (in_array($value, ForumSlug::RESERVED, true)) {
                $fail('Dieser Slug ist reserviert.');
            } elseif (ForumSlug::taken($value, $record?->getKey())) {
                $fail('Dieser Slug ist bereits vergeben.');
            }
        };
    }
}
