<?php

namespace App\Forum\Moderation;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Entry in the forum activity log for a moderation action; properties are ids only, never contents. */
class ModerationLog
{
    /** @param  array<string, int|list<int>|null>  $ids */
    public static function record(User $moderator, string $event, Model $subject, array $ids): void
    {
        activity('forum')->causedBy($moderator)->performedOn($subject)->withProperties($ids)->log($event);
    }
}
