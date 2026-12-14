<?php

namespace App\Http\Controllers\Site\Forum;

use App\Forum\ForumAccess;
use App\Forum\ThreadReads;
use App\Models\Forum;
use App\Models\User;
use App\View\PageMeta;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/** Thread list of a forum: pinned threads first, then by last post. */
class ForumController
{
    public function __invoke(Request $request, Forum $forum, ThreadReads $reads): View
    {
        /** @var User|null $viewer */
        $viewer = $request->user();

        // Invisible forums do not exist for the visitor.
        abort_unless($forum->isVisibleTo($viewer), 404);

        $threads = $forum->threads()
            ->listed()
            ->with(['author', 'lastPost.author.media'])
            ->withExists('poll')
            ->orderByDesc('is_pinned')
            ->orderByDesc('last_posted_at')
            ->orderByDesc('id')
            ->paginate((int) config('stvc.forum.threads_per_page'))
            ->onEachSide(1);

        abort_if($threads->currentPage() > max(1, $threads->lastPage()), 404);

        $unread = $viewer?->isVerifiedMember()
            ? $reads->unreadThreadIds($viewer, $threads->getCollection())
            : [];

        return view('site.forum.show', [
            'forum' => $forum,
            'threads' => $threads,
            'unread' => array_flip($unread),
            'meta' => new PageMeta(
                title: $threads->currentPage() > 1 ? "{$forum->name} – Seite {$threads->currentPage()}" : $forum->name,
                description: filled($forum->description) ? $forum->description : "Themen im Forum {$forum->name}.",
                // Lists from page 2 on stay out of the index (P32), and so do non-public forums.
                index: $threads->currentPage() === 1 && $forum->access === ForumAccess::All,
                breadcrumbs: [
                    ['label' => 'Startseite', 'url' => '/'],
                    ['label' => 'Forum', 'url' => route('forum.index', [], false)],
                    ['label' => $forum->name, 'url' => null],
                ],
            ),
        ]);
    }
}
