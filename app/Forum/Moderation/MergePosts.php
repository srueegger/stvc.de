<?php

namespace App\Forum\Moderation;

use App\Forum\ForumCounters;
use App\Models\ForumPost;
use App\Models\ForumThread;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * A moderator merges at least two posts of one thread by the same author (same account, or
 * same name for posts without account). The oldest keeps id and time and gets the contents
 * in chronological order, separated by <hr>; the others are soft-deleted without
 * ForumPostDeleted (no points are deducted) and remember the keeper (merged_into_post_id).
 */
class MergePosts
{
    public const TOO_FEW_MESSAGE = 'Wähle mindestens zwei Beiträge aus.';

    public const FOREIGN_MESSAGE = 'Die Auswahl enthält Beiträge, die es in diesem Thema nicht (mehr) gibt.';

    public const AUTHORS_MESSAGE = 'Zusammenfügen lassen sich nur Beiträge desselben Autors.';

    public const VISIBILITY_MESSAGE = 'Ausgeblendete und sichtbare Beiträge lassen sich nicht zusammenfügen.';

    /**
     * Why these posts cannot be merged, or null when they can.
     *
     * @param  array<mixed>  $postIds
     */
    public function problem(ForumThread $thread, array $postIds): ?string
    {
        $ids = self::ids($postIds);

        if (count($ids) < 2) {
            return self::TOO_FEW_MESSAGE;
        }

        $posts = $this->posts($thread, $ids);

        if ($posts->count() !== count($ids)) {
            return self::FOREIGN_MESSAGE;
        }

        if ($posts->map(fn (ForumPost $post): string => self::authorKey($post))->unique()->count() !== 1) {
            return self::AUTHORS_MESSAGE;
        }

        // The keeper keeps its own is_hidden: mixing would publish hidden or hide visible text.
        if ($posts->pluck('is_hidden')->unique()->count() !== 1) {
            return self::VISIBILITY_MESSAGE;
        }

        return null;
    }

    /**
     * @param  array<mixed>  $postIds
     *
     * @throws ValidationException
     */
    public function handle(User $moderator, ForumThread $thread, array $postIds): ForumPost
    {
        Gate::forUser($moderator)->authorize('moderate', $thread);

        $problem = $this->problem($thread, $postIds);

        if ($problem !== null) {
            throw ValidationException::withMessages(['posts' => $problem]);
        }

        $posts = $this->posts($thread, self::ids($postIds));
        /** @var ForumPost $keeper problem() ensures at least two posts */
        $keeper = $posts->first();
        $merged = $posts->slice(1)->values();

        DB::transaction(function () use ($moderator, $thread, $posts, $keeper, $merged): void {
            // The cast filters the joined body again with ForumHtml.
            $keeper->forceFill([
                'body' => $posts->map(fn (ForumPost $post): string => (string) $post->body)->implode('<hr>'),
                'edited_at' => now(),
                'edited_by_id' => $moderator->id,
                'locally_modified_at' => now(),
            ])->save();

            $merged->each(function (ForumPost $post) use ($keeper): void {
                // Permalinks (also links in legacy posts) lead to the keeper from now on.
                $post->forceFill(['locally_modified_at' => now(), 'merged_into_post_id' => $keeper->id])->save();
                $post->delete();
            });

            ForumCounters::thread($thread);
            ForumCounters::forum($thread->forum);
        });

        ModerationLog::record($moderator, 'posts-merged', $keeper, [
            'post_id' => $keeper->id,
            'merged_post_ids' => $merged->map(fn (ForumPost $post): int => $post->id)->all(),
            'thread_id' => $thread->id,
        ]);

        return $keeper;
    }

    /**
     * @param  array<int>  $ids
     * @return Collection<int, ForumPost> oldest first
     */
    private function posts(ForumThread $thread, array $ids): Collection
    {
        return $thread->posts()->whereKey($ids)->orderBy('created_at')->orderBy('id')->get();
    }

    /**
     * @param  array<mixed>  $postIds
     * @return list<int>
     */
    private static function ids(array $postIds): array
    {
        $ids = array_filter($postIds, fn (mixed $id): bool => is_int($id) || (is_string($id) && ctype_digit($id)));

        return array_values(array_unique(array_map(intval(...), $ids)));
    }

    private static function authorKey(ForumPost $post): string
    {
        return $post->author_id !== null ? 'id:'.$post->author_id : 'name:'.$post->author_name;
    }
}
