<?php

namespace App\Filament\Resources\Redirects\Schemas;

use App\Models\Redirect;
use Closure;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class RedirectForm
{
    /** Allowed HTTP status codes with their labels. */
    public const STATUS_CODES = [
        301 => '301 – dauerhaft verschoben',
        302 => '302 – vorübergehend verschoben',
    ];

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('from_path')
                    ->label('Alter Pfad')
                    ->helperText('Wird beim Speichern normalisiert: Kleinschreibung, ohne Domain, Parameter alphabetisch sortiert.')
                    ->required()
                    ->maxLength(500)
                    ->rule(fn (?Redirect $record): Closure => self::uniqueNormalizedPath($record))
                    ->columnSpanFull(),
                TextInput::make('to_url')
                    ->label('Ziel')
                    ->helperText('Absoluter Pfad (z. B. /magazin/news, nicht //…) oder vollständige http(s)-URL')
                    ->required()
                    ->maxLength(2048)
                    ->regex(Redirect::TARGET_PATTERN)
                    ->rule(fn (Get $get): Closure => self::notItsOwnSource($get('from_path')))
                    ->columnSpanFull(),
                Select::make('status_code')
                    ->label('Statuscode')
                    ->options(self::STATUS_CODES)
                    ->default(array_key_first(self::STATUS_CODES))
                    ->required()
                    ->in(array_keys(self::STATUS_CODES)),
            ]);
    }

    private static function uniqueNormalizedPath(?Redirect $record): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($record): void {
            $exists = Redirect::query()
                ->where('from_path', Redirect::normalizePath((string) $value))
                ->when($record?->exists, fn ($query) => $query->whereKeyNot($record->getKey()))
                ->exists();

            if ($exists) {
                $fail('Für diesen Pfad gibt es bereits eine Weiterleitung.');
            }
        };
    }

    /**
     * Target equal to the source after the same normalization as from_path
     * (Redirect::normalizePath) would loop forever. Full URLs count only on this
     * site's host; the same path on another host is no loop.
     */
    private static function notItsOwnSource(mixed $from): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($from): void {
            if (! is_string($from) || trim($from) === '' || ! is_string($value)) {
                return;
            }

            $host = parse_url($value, PHP_URL_HOST);
            if (is_string($host) && mb_strtolower($host) !== mb_strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST))) {
                return;
            }

            if (Redirect::normalizePath($value) === Redirect::normalizePath($from)) {
                $fail('Das Ziel darf nicht der alte Pfad selbst sein (Weiterleitungsschleife).');
            }
        };
    }
}
