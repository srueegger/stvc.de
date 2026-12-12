<?php

namespace App\Filament\Resources\Members;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Derived account status for the member administration.
 */
enum MemberStatus: string
{
    case Anonymized = 'anonymized';
    case LegacyOpen = 'legacy_open';
    case Reclaimed = 'reclaimed';
    case New = 'new';

    public static function of(User $user): self
    {
        return match (true) {
            $user->isAnonymized() => self::Anonymized,
            $user->isLegacyUnclaimed() => self::LegacyOpen,
            $user->is_legacy && $user->claimed_at !== null => self::Reclaimed,
            default => self::New,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Anonymized => 'Anonymisiert',
            self::LegacyOpen => 'Altkonto offen',
            self::Reclaimed => 'Zurückgeholt',
            self::New => 'Neu',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Anonymized => 'gray',
            self::LegacyOpen => 'warning',
            self::Reclaimed => 'success',
            self::New => 'info',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $case) => [$case->value => $case->label()])->all();
    }

    /**
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    public function scope(Builder $query): Builder
    {
        return match ($this) {
            self::Anonymized => $query->whereNotNull('anonymized_at'),
            self::LegacyOpen => $query->whereNull('anonymized_at')->where('is_legacy', true)->whereNull('claimed_at'),
            self::Reclaimed => $query->whereNull('anonymized_at')->where('is_legacy', true)->whereNotNull('claimed_at'),
            self::New => $query->whereNull('anonymized_at')->where('is_legacy', false),
        };
    }
}
