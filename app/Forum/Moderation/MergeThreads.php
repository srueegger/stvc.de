<?php

namespace App\Forum\Moderation;

use App\Forum\ForumCounters;
use App\Models\ForumPost;
use App\Models\ForumSubscription;
use App\Models\ForumThread;
use App\Models\ForumThreadRead;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * A moderator merges a thread (source) into another one (target), given by id or URL. All
 * posts move into the target (their order follows created_at, so permalinks find them); the
 * source keeps merged_into_id and redirects. Subscriptions move without duplicates; the read
 * state of the source is dropped (the merged thread may hold posts the member has not seen).
 */
class MergeThreads
{
    public const INPUT_MESSAGE = 'Gib die Nummer oder die Adresse eines Themas an.';

    public const MISSING_MESSAGE = 'Dieses Thema gibt es nicht.';

    public const SAME_MESSAGE = 'Ein Thema lässt sich nicht mit sich selbst zusammenfügen.';

    public const NOT_MODERATED_MESSAGE = 'Du moderierst das Forum dieses Themas nicht.';

    public const SOURCE_MESSAGE = 'Dieses Thema wurde bereits zusammengefügt.';

    /**
     * The target for a thread number or thread URL, as far as the moderator may merge into it.
     *
     * @throws ValidationException (key "target")
     */
    public function target(User $moderator, ForumThread $source, string $input): ForumThread
    {
        $input = trim($input);

        $id = match (true) {
            preg_match('/^\d+$/', $input) === 1 => (int) $input,
            preg_match('#/forum/thema/(\d+)(?:[-/?\#]|$)#', $input, $match) === 1 => (int) $match[1],
            default => throw ValidationException::withMessages(['target' => self::INPUT_MESSAGE]),
        };

        $target = ForumThread::query()->find($id)?->finalTarget();

        if ($target === null || $target->trashed() || $target->merged_into_id !== null || ! $target->forum->isVisibleTo($moderator)) {
            throw ValidationException::withMessages(['target' => self::MISSING_MESSAGE]);
        }

        if ($target->is($source)) {
            throw ValidationException::withMessages(['target' => self::SAME_MESSAGE]);
        }

        if (Gate::forUser($moderator)->denies('moderate', $target)) {
            throw ValidationException::withMessages(['target' => self::NOT_MODERATED_MESSAGE]);
        }

        return $target;
    }

    /**
     * @throws ValidationException
     */
    public function handle(User $moderator, ForumThread $source, string $target): ForumThread
    {
        Gate::forUser($moderator)->authorize('moderate', $source);

        if ($source->merged_into_id !== null) {
            throw ValidationException::withMessages(['target' => self::SOURCE_MESSAGE]);
        }

        $target = $this->target($moderator, $source, $target);

        DB::transaction(function () use ($source, $target): void {
            // Moves deleted posts too, so the source is empty; no body changes (no ForumHtml needed).
            ForumPost::withTrashed()->where('thread_id', $source->id)
                ->update(['thread_id' => $target->id, 'locally_modified_at' => now()]);

            $subscribed = ForumSubscription::query()->where('thread_id', $target->id)->pluck('user_id');
            ForumSubscription::query()->where('thread_id', $source->id)->whereIn('user_id', $subscribed)->delete();
            ForumSubscription::query()->where('thread_id', $source->id)->update(['thread_id' => $target->id]);
            ForumThreadRead::query()->where('thread_id', $source->id)->delete();

            $source->forceFill(['merged_into_id' => $target->id, 'locally_modified_at' => now()])->save();
            $target->forceFill(['locally_modified_at' => now()])->save();

            ForumCounters::thread($source);
            ForumCounters::thread($target);
            ForumCounters::forum($source->forum);

            if (! $target->forum->is($source->forum)) {
                ForumCounters::forum($target->forum);
            }
        });

        ModerationLog::record($moderator, 'threads-merged', $source, [
            'source_thread_id' => $source->id,
            'target_thread_id' => $target->id,
        ]);

        // The posts moved by a bulk update: the index needs the target's thread_id and title.
        // Last: an engine error must not skip the log.
        $target->syncPostsToSearch();

        return $target;
    }
}
