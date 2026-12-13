<?php

namespace App\Search;

use App\Models\Forum;
use App\Models\ForumPost;
use App\Models\ForumThread;
use App\Models\User;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Log;
use Laravel\Scout\Engines\CollectionEngine;
use Laravel\Scout\Engines\DatabaseEngine;

/**
 * Search over the posts of the forums the viewer may see. Only the term reaches the engine as
 * query; the forum filter (forum_id IN visible forums) is built here, never from the request.
 * Every hit is checked again against the database (ForumPost::scopeVisibleTo, not hidden,
 * listed thread), so a stale index exposes nothing. An engine failure is logged and
 * surfaces as SearchUnavailable.
 */
class ForumSearch
{
    /**
     * @return LengthAwarePaginator<int, ForumPost> hits with thread.forum and author.media loaded; ?q= in the links
     *
     * @throws SearchUnavailable when the search engine fails
     */
    public function search(string $term, ?User $viewer, int $page): LengthAwarePaginator
    {
        $term = GroupedSearch::normalize($term);
        $page = max(1, $page);
        $perPage = (int) config('stvc.forum.search_per_page');
        $forumIds = Forum::query()->visibleTo($viewer)->pluck('id')->all();

        if (! GroupedSearch::isSearchable($term) || $forumIds === []) {
            return $this->paginator([], 0, $perPage, $page, $term);
        }

        $search = ForumPost::search($term)->query(fn (Builder $query) => $this->checkInDatabase($query, $viewer));

        if ($this->engineFiltersIndex()) {
            $search->whereIn('forum_id', $forumIds);
        }

        try {
            $found = $search->paginate($perPage, 'page', $page);
        } catch (Exception $e) {
            Log::error('Forensuche nicht verfügbar: Die Suchmaschine hat einen Fehler gemeldet.', ['exception' => $e]);

            throw new SearchUnavailable('Die Suche ist gerade nicht verfügbar.', previous: $e);
        }

        return $this->paginator($found->items(), $found->total(), $perPage, $page, $term);
    }

    /**
     * Database check of the hits: not deleted (Scout loads hits withTrashed), visible to the
     * viewer, not hidden (not even for moderators), in a listed thread.
     *
     * @param  Builder<ForumPost>  $query
     * @return Builder<ForumPost>
     */
    private function checkInDatabase(Builder $query, ?User $viewer): Builder
    {
        return $query
            ->whereNull($query->qualifyColumn('deleted_at'))
            ->visibleTo($viewer)
            ->where($query->qualifyColumn('is_hidden'), false)
            ->whereHas('thread', function (Builder $thread): void {
                /** @var Builder<ForumThread> $thread */
                $thread->listed();
            })
            ->with(['thread.forum', 'author.media']);
    }

    /**
     * The collection and database drivers (tests, local runs without Meilisearch) filter in SQL
     * on forum_posts, which has no forum_id column; there the database check alone restricts
     * the forums.
     */
    private function engineFiltersIndex(): bool
    {
        $engine = (new ForumPost)->searchableUsing();

        return ! $engine instanceof CollectionEngine && ! $engine instanceof DatabaseEngine;
    }

    /**
     * @param  array<int, ForumPost>  $items
     * @return LengthAwarePaginator<int, ForumPost>
     */
    private function paginator(array $items, int $total, int $perPage, int $page, string $term): LengthAwarePaginator
    {
        return (new LengthAwarePaginator($items, $total, $perPage, $page, [
            'path' => route('forum.search', [], false),
            'pageName' => 'page',
        ]))->appends('q', $term);
    }
}
