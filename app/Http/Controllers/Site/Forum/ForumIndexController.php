<?php

namespace App\Http\Controllers\Site\Forum;

use App\Forum\ThreadReads;
use App\Models\Forum;
use App\Models\ForumCategory;
use App\Models\ForumThread;
use App\Models\User;
use App\View\PageMeta;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;

/** Forum overview: categories as sections, in each the forums the visitor may see. */
class ForumIndexController
{
    /** Newest threads shown next to each forum. */
    private const LATEST = 2;

    public function __invoke(Request $request, ThreadReads $reads): View
    {
        /** @var User|null $viewer */
        $viewer = $request->user();

        $categories = ForumCategory::query()
            ->whereHas('forums', fn (Builder $q) => $q->visibleTo($viewer))
            ->with(['forums' => fn (HasMany $q) => $q
                ->visibleTo($viewer)
                ->orderBy('position')
                ->orderBy('name'),
            ])
            ->orderBy('position')
            ->orderBy('name')
            ->get();

        $forums = $categories->flatMap(fn (ForumCategory $c) => $c->forums)->values();
        $unread = $viewer?->isVerifiedMember() ? $reads->unreadForumIds($viewer, $forums) : [];

        return view('site.forum.index', [
            'categories' => $categories,
            'latest' => $this->latestThreads($forums->map(fn (Forum $forum): int => $forum->id)->all()),
            'unread' => array_flip($unread),
            'meta' => new PageMeta(
                title: 'Forum',
                description: 'Das Forum der STVC-Community: Diskussionen rund um Star Trek.',
                breadcrumbs: [
                    ['label' => 'Startseite', 'url' => '/'],
                    ['label' => 'Forum', 'url' => null],
                ],
            ),
        ]);
    }

    /**
     * The newest listed threads of every forum (by last post), LATEST per forum, in one query.
     *
     * @param  list<int>  $forumIds
     * @return array<int, list<ForumThread>>
     */
    private function latestThreads(array $forumIds): array
    {
        if ($forumIds === []) {
            return [];
        }

        $ranked = ForumThread::query()
            ->listed()
            ->whereIn('forum_id', $forumIds)
            ->whereNotNull('last_post_id')
            ->select('id')
            ->selectRaw('ROW_NUMBER() OVER (PARTITION BY forum_id ORDER BY last_posted_at DESC, id DESC) AS forum_rank');

        return ForumThread::query()
            ->joinSub($ranked, 'ranked', 'ranked.id', '=', 'forum_threads.id')
            ->where('ranked.forum_rank', '<=', self::LATEST)
            ->select('forum_threads.*')
            ->with('lastPost.author.media')
            ->orderByDesc('last_posted_at')
            ->get()
            ->groupBy('forum_id')
            ->map(fn ($threads): array => $threads->values()->all())
            ->all();
    }
}
