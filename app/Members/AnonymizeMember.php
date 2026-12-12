<?php

namespace App\Members;

use App\Members\Events\MemberAnonymized;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Deletes a member account by anonymizing it: no personal data stays, the row
 * remains for the content of the member ("Ehemaliges Mitglied").
 *
 * Sessions: the auth provider "members" (AppServiceProvider) never returns an
 * anonymized account, so every session and remember cookie of it ends with the
 * next request, whatever the session driver.
 */
final class AnonymizeMember
{
    /** Nickname of deleted accounts; reserved at registration. */
    public const NAME_PATTERN = '/^geloescht-\d+$/i';

    public static function nameFor(User $user): string
    {
        return 'geloescht-'.$user->getKey();
    }

    public function handle(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $email = $user->email;

            $user->forceFill([
                'name' => self::nameFor($user),
                'email' => null,
                'password' => null,
                'remember_token' => null,
                'pending_roles' => null,
                'anonymized_at' => now(),
            ])->save();

            $user->profile()->delete();
            $user->awards()->detach();
            $user->setRelation('profile', null);
            // Files only after the commit: a rolled back anonymization (e.g. a failing
            // listener) must not leave media rows without their files.
            DB::afterCommit(fn () => $user->clearMediaCollection('avatar'));
            $user->syncRoles([]);

            // Open reset or reclaim links of the old address.
            if (filled($email)) {
                DB::table('password_reset_tokens')->where('email', $email)->delete();
            }

            event(new MemberAnonymized($user));
        });
    }
}
