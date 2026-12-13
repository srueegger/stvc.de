<?php

namespace App\Forum\Listeners;

use App\Forum\ReportStatus;
use App\Members\Events\MemberAnonymized;
use App\Models\ForumReport;
use App\Models\ForumSubscription;
use App\Models\ForumThreadRead;
use Illuminate\Support\Facades\DB;

/**
 * A deleted account leaves no forum data about the person: subscriptions, read markers, own
 * open reports and moderator assignments go. Posts and threads stay and show "Ehemaliges
 * Mitglied"; handled reports stay for the moderation history. Runs synchronously inside the
 * transaction of AnonymizeMember: if it fails, the whole deletion is rolled back.
 */
final class HandleMemberAnonymized
{
    public function handle(MemberAnonymized $event): void
    {
        $userId = $event->user->id;

        ForumSubscription::query()->where('user_id', $userId)->delete();
        ForumThreadRead::query()->where('user_id', $userId)->delete();
        ForumReport::query()->where('reporter_id', $userId)->where('status', ReportStatus::Open->value)->delete();
        DB::table('forum_moderator')->where('user_id', $userId)->delete();
    }
}
