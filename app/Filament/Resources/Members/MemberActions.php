<?php

namespace App\Filament\Resources\Members;

use App\Filament\Resources\Members\Schemas\MemberForm;
use App\Members\AdminGuard;
use App\Members\AnonymizeMember;
use App\Models\Forum;
use App\Models\User;
use App\Notifications\ReclaimAccountNotification;
use App\Points\MemberStanding;
use App\Points\PointReason;
use App\Points\Points;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Spatie\Permission\Models\Role;

/**
 * Record actions of the member administration; every one is logged (activitylog "members").
 */
final class MemberActions
{
    /**
     * @return list<Action>
     */
    public static function all(): array
    {
        return [self::adjustPoints(), self::grantBonus(), self::sendReclaimLink(), self::confirmRoles(), self::anonymize()];
    }

    /** Largest absolute amount of one manual correction. */
    public const MAX_POINTS_ADJUSTMENT = 100000;

    /** Books a manual correction of the points (also in the week, month and year statistics). */
    public static function adjustPoints(): Action
    {
        return Action::make('adjustPoints')
            ->label('Punkte korrigieren')
            ->icon('heroicon-o-calculator')
            ->modalHeading('Punkte korrigieren')
            ->modalDescription('Der Betrag wird gebucht, positiv erhöht und negativ senkt den Punktestand.')
            ->schema([
                TextInput::make('amount')
                    ->label('Betrag')
                    ->required()
                    ->integer()
                    ->minValue(-self::MAX_POINTS_ADJUSTMENT)
                    ->maxValue(self::MAX_POINTS_ADJUSTMENT)
                    ->notIn([0, '0', '-0'])
                    ->validationMessages(['not_in' => 'Der Betrag darf nicht 0 sein.']),
                TextInput::make('reason')
                    ->label('Grund')
                    ->required()
                    ->maxLength(255),
            ])
            ->visible(fn (User $record): bool => self::canManagePoints($record))
            ->action(function (User $record, array $data): void {
                if (! self::canManagePoints($record)) {
                    return;
                }

                $amount = (int) $data['amount'];
                $reason = trim((string) $data['reason']);

                DB::transaction(function () use ($record, $amount, $reason): void {
                    Points::adjust($record, $amount, PointReason::Adjustment, auth()->user(), $reason, statistics: true);

                    activity('members')->performedOn($record)->causedBy(auth()->user())
                        ->withProperties(['amount' => $amount, 'reason' => $reason])
                        ->log('points-adjusted');
                });

                Notification::make()->title('Punkte wurden gebucht.')->success()->send();
            });
    }

    /**
     * Changes the bonus points (500 points each in the character points). Not a point booking:
     * `Points::adjust` refuses an amount of 0, so the change is protocolled in the activity log.
     */
    public static function grantBonus(): Action
    {
        return Action::make('grantBonus')
            ->label('Bonuspunkte vergeben')
            ->icon('heroicon-o-gift')
            ->modalHeading('Bonuspunkte vergeben')
            ->modalDescription(fn (User $record): string => 'Aktuell '.(int) $record->bonus_points.' Bonuspunkte. Negative Anzahlen nehmen welche zurück, der Stand bleibt mindestens 0.')
            ->schema(fn (User $record): array => [
                TextInput::make('amount')
                    ->label('Anzahl')
                    ->required()
                    ->integer()
                    ->minValue(-self::MAX_POINTS_ADJUSTMENT)
                    ->maxValue(self::MAX_POINTS_ADJUSTMENT)
                    ->notIn([0, '0', '-0'])
                    ->validationMessages(['not_in' => 'Die Anzahl darf nicht 0 sein.'])
                    ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                        if ((int) User::query()->whereKey($record->id)->value('bonus_points') + (int) $value < 0) {
                            $fail('Die Bonuspunkte dürfen nicht unter 0 fallen.');
                        }
                    }),
                TextInput::make('reason')
                    ->label('Grund')
                    ->required()
                    ->maxLength(255),
            ])
            ->visible(fn (User $record): bool => self::canManagePoints($record))
            ->action(function (User $record, array $data): void {
                if (! self::canManagePoints($record)) {
                    return;
                }

                $amount = (int) $data['amount'];
                $reason = trim((string) $data['reason']);

                $changed = DB::transaction(function () use ($record, $amount, $reason): bool {
                    $locked = User::query()->whereKey($record->id)->lockForUpdate()->firstOrFail();
                    $from = (int) $locked->bonus_points;
                    $to = $from + $amount;

                    if ($to < 0) {
                        return false;
                    }

                    $locked->forceFill(['bonus_points' => $to])->saveQuietly();
                    $record->setAttribute('bonus_points', $to);
                    $record->syncOriginalAttribute('bonus_points');

                    activity('members')->performedOn($record)->causedBy(auth()->user())
                        ->withProperties(['from' => $from, 'to' => $to, 'amount' => $amount, 'reason' => $reason])
                        ->log('bonus-points-changed');

                    return true;
                });

                if (! $changed) {
                    Notification::make()->title('Die Bonuspunkte dürfen nicht unter 0 fallen.')->danger()->send();

                    return;
                }

                MemberStanding::refresh($record);

                Notification::make()->title('Bonuspunkte wurden geändert.')->success()->send();
            });
    }

    public static function sendReclaimLink(): Action
    {
        return Action::make('sendReclaimLink')
            ->label('Link zum Zurückholen senden')
            ->icon('heroicon-o-envelope')
            ->requiresConfirmation()
            ->visible(fn (User $record): bool => $record->isLegacyUnclaimed() && ! $record->isAnonymized() && filled($record->email))
            ->action(function (User $record): void {
                if (! $record->isLegacyUnclaimed() || blank($record->email)) {
                    return;
                }

                $token = Password::broker('reclaim')->createToken($record);
                $record->notify(new ReclaimAccountNotification($token));

                activity('members')->performedOn($record)->causedBy(auth()->user())->log('reclaim-link-sent');

                Notification::make()->title('Link zum Zurückholen wurde versendet.')->success()->send();
            });
    }

    /**
     * Takes over the roles and the forum moderator assignments the legacy import set aside
     * for a reclaimed account (spec: they grant nothing before an admin confirmed them).
     */
    public static function confirmRoles(): Action
    {
        return Action::make('confirmRoles')
            ->label('Vorgemerkte Rollen bestätigen')
            ->icon('heroicon-o-shield-check')
            ->requiresConfirmation()
            ->modalDescription(fn (User $record): string => self::pendingDescription($record))
            ->visible(fn (User $record): bool => self::canConfirmRoles($record))
            ->action(function (User $record): void {
                if (! self::canConfirmRoles($record)) {
                    return;
                }

                $roles = array_values(array_intersect((array) $record->pending_roles, array_keys(MemberForm::ROLES)));
                $forums = array_keys(self::pendingForums($record));

                DB::transaction(function () use ($record, $roles, $forums): void {
                    $record->assignRole(array_map(fn (string $name) => Role::findOrCreate($name, 'web'), $roles));
                    $record->forceFill(['pending_roles' => null])->save();

                    DB::table('forum_moderator')->where('user_id', $record->id)->whereIn('forum_id', $forums)
                        ->whereNull('confirmed_at')->update(['confirmed_at' => now()]);

                    activity('members')->performedOn($record)->causedBy(auth()->user())
                        ->withProperties(['roles' => $roles, 'forums' => $forums])
                        ->log('pending-roles-confirmed');
                });

                Notification::make()->title('Rollen wurden übernommen.')->success()->send();
            });
    }

    public static function anonymize(): Action
    {
        return Action::make('anonymize')
            ->label('Konto anonymisieren')
            ->icon('heroicon-o-user-minus')
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading('Konto anonymisieren?')
            ->modalDescription('Persönliche Daten, Profil und Avatar werden entfernt und das Konto kann sich nicht mehr anmelden. Beiträge bleiben als „Ehemaliges Mitglied“ erhalten. Das lässt sich nicht rückgängig machen.')
            ->visible(fn (User $record): bool => self::canAnonymize($record))
            ->action(function (User $record): void {
                if (! self::canAnonymize($record)) {
                    Notification::make()->title('Dieses Konto kann nicht anonymisiert werden.')->danger()->send();

                    return;
                }

                $was = ['legacy' => (bool) $record->is_legacy, 'roles' => $record->getRoleNames()->all()];

                DB::transaction(function () use ($record, $was): void {
                    app(AnonymizeMember::class)->handle($record);

                    activity('members')->performedOn($record)->causedBy(auth()->user())
                        ->withProperties($was)
                        ->log('anonymized');
                });

                Notification::make()->title('Konto wurde anonymisiert.')->success()->send();
            });
    }

    /** Only confirmed admins, and only for accounts that are still there. */
    private static function canManagePoints(User $record): bool
    {
        return auth()->user()?->isForumAdmin() === true && ! $record->isAnonymized();
    }

    private static function canConfirmRoles(User $record): bool
    {
        return ! $record->isAnonymized()
            && $record->is_legacy
            && $record->isClaimed()
            && (filled($record->pending_roles) || self::pendingForums($record) !== []);
    }

    private static function pendingDescription(User $record): string
    {
        $parts = [];

        if (filled($record->pending_roles)) {
            $parts[] = 'Folgende Rollen werden übernommen: '.implode(', ', (array) $record->pending_roles).'.';
        }

        if (($forums = self::pendingForums($record)) !== []) {
            $parts[] = 'Moderation folgender Foren wird bestätigt: '.implode(', ', $forums).'.';
        }

        return implode(' ', $parts);
    }

    /**
     * Forums with a pending moderator assignment of the member from the legacy import.
     *
     * @return array<int, string> forum names by id
     */
    private static function pendingForums(User $record): array
    {
        return Forum::query()
            ->whereHas('pendingModerators', fn (Builder $query) => $query->whereKey($record->id))
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    /** Not the own account, not the last admin (ruling P12). */
    private static function canAnonymize(User $record): bool
    {
        return ! $record->isAnonymized()
            && ! $record->is(auth()->user())
            && ! AdminGuard::isLastAdmin($record);
    }
}
