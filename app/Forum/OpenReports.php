<?php

namespace App\Forum;

use App\Models\Forum;
use App\Models\ForumReport;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Open reports a moderator works on: those of posts (not deleted, in threads not deleted)
 * in forums the member moderates. Read per request, never cached (user-dependent).
 */
class OpenReports
{
    /** Whether the member moderates at least one forum (report queue, navigation). */
    public static function available(User $user): bool
    {
        return Forum::query()->moderatedBy($user)->exists();
    }

    /** @return Builder<ForumReport> */
    public static function query(User $user): Builder
    {
        return ForumReport::query()
            ->where('status', ReportStatus::Open->value)
            ->whereHas('post', fn (Builder $post) => $post
                ->whereHas('thread', fn (Builder $thread) => $thread
                    ->whereHas('forum', fn (Builder $forum) => $forum->moderatedBy($user))));
    }

    public static function count(User $user): int
    {
        return self::query($user)->count();
    }
}
