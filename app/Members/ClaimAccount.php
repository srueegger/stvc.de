<?php

namespace App\Members;

use App\Models\User;
use App\Points\MemberStanding;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

/**
 * Activates an account through a reset or reclaim link: new password, claimed,
 * address verified (the link proves it), role `mitglied`. Roles from
 * `pending_roles` stay only noted until an admin confirms them (Task 8).
 */
final class ClaimAccount
{
    public function handle(User $user, string $password): void
    {
        DB::transaction(function () use ($user, $password): void {
            $user->password = $password;
            $user->claimed_at ??= now();
            $user->email_verified_at ??= now();
            $user->save();

            $user->assignRole(Role::findOrCreate('mitglied', 'web'));
        });

        MemberStanding::refresh($user);
    }
}
