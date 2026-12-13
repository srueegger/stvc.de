<?php

namespace App\Filament\Resources\Members;

use App\Filament\Resources\Members\Schemas\MemberForm;
use App\Members\AdminGuard;
use App\Members\AnonymizeMember;
use App\Models\Forum;
use App\Models\User;
use App\Notifications\ReclaimAccountNotification;
use Filament\Actions\Action;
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
        return [self::sendReclaimLink(), self::confirmRoles(), self::anonymize()];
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
