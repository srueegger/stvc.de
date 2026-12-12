<?php

namespace App\Members\Events;

use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A member deleted the account; the user row stays as "Ehemaliges Mitglied" so
 * posts, messages and guestbook entries keep a valid author. Plans 2b and 2d
 * listen to this to treat their own content. Dispatched inside the transaction
 * of AnonymizeMember: a failing listener rolls the anonymization back.
 */
final class MemberAnonymized
{
    use Dispatchable;

    public function __construct(public readonly User $user) {}
}
