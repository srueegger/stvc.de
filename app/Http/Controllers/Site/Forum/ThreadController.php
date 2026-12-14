<?php

namespace App\Http\Controllers\Site\Forum;

use App\Forum\ForumAccess;
use App\Forum\ThreadReads;
use App\Models\ForumPost;
use App\Models\ForumReport;
use App\Models\ForumSubscription;
use App\Models\ForumThread;
use App\Models\Poll;
use App\Models\User;
use App\View\Excerpt;
use App\View\PageMeta;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;

/** A thread page: 20 posts per page, oldest first. */
class ThreadController
{
    /** Session key: ids of the threads whose view was counted in this session. */
    public const VIEWED_SESSION_KEY = 'forum.viewed_threads';

    public function __invoke(Request $request, ThreadReads $reads, string $thread, ?string $slug = null): View|RedirectResponse
    {
        /** @var User|null $viewer */
        $viewer = $request->user();

        $thread = ForumThread::withTrashed()->with('forum')->withExists('poll')->find((int) $thread);

        abort_if($thread === null || $thread->trashed() || ! $thread->forum->isVisibleTo($viewer), 404);

        // Merged threads lead to the thread they ended up in, if it is still there and visible.
        if ($thread->merged_into_id !== null) {
            $target = $thread->finalTarget();

            abort_if($target->merged_into_id !== null || $target->trashed() || ! $target->forum->isVisibleTo($viewer), 404);

            return redirect()->to($target->url(), 301);
        }

        $page = Paginator::resolveCurrentPage();

        if ($slug !== $thread->slug()) {
            return redirect()->to($thread->url($page), 301);
        }

        $forum = $thread->forum;
        $moderator = $viewer !== null && $forum->isModeratedBy($viewer);

        $posts = $thread->posts()
            ->when(! $moderator, fn ($q) => $q->where('is_hidden', false))
            ->with('author.media')
            ->orderBy('created_at')
            ->orderBy('id')
            ->paginate((int) config('stvc.forum.posts_per_page'))
            ->onEachSide(1);

        abort_if($posts->currentPage() > max(1, $posts->lastPage()), 404);

        // The policies (edit, delete) read post->thread->forum: no query per post.
        $posts->getCollection()->each(fn (ForumPost $post) => $post->setRelation('thread', $thread));

        $this->countView($request, $thread);

        $subscription = null;

        if ($viewer?->isVerifiedMember()) {
            $reads->markRead($viewer, $thread);
            $subscription = ForumSubscription::query()
                ->where('user_id', $viewer->id)
                ->where('thread_id', $thread->id)
                ->first();

            // NotifySubscribers mails a subscriber once until the next visit.
            if ($subscription?->notified_at !== null) {
                $subscription->update(['notified_at' => null]);
            }
        }

        $title = $posts->currentPage() > 1 ? "{$thread->title} – Seite {$posts->currentPage()}" : $thread->title;
        $public = $forum->access === ForumAccess::All;
        // Hidden posts (shown to moderators) never end up in the description.
        $teaser = Excerpt::from($posts->getCollection()->firstWhere('is_hidden', false)?->body);

        $canReply = $viewer !== null && $viewer->can('reply', $thread);

        // Posts of this page the member reported already: "Gemeldet" instead of the form.
        $reported = $viewer?->isVerifiedMember()
            ? ForumReport::query()->where('reporter_id', $viewer->id)->whereIn('post_id', $posts->getCollection()->modelKeys())->pluck('post_id')->map(fn ($id): int => (int) $id)->all()
            : [];

        return view('site.forum.thread', [
            'thread' => $thread,
            // Only threads with a poll cost the extra query (existence comes with the thread).
            'poll' => $thread->getAttribute('poll_exists') ? Poll::query()->where('thread_id', $thread->id)->first()?->setRelation('thread', $thread) : null,
            'postCounts' => $this->postCounts($posts->getCollection()),
            'forum' => $forum,
            'posts' => $posts,
            'canReply' => $canReply,
            // Subscribe button for verified members (null: not a verified member).
            'subscribed' => $viewer?->isVerifiedMember() ? $subscription !== null : null,
            'reportedPostIds' => $reported,
            // Moderation menus (and the Filament assets) only for moderators of the forum.
            'moderates' => $moderator,
            'firstPostId' => $moderator ? $thread->firstPost()?->id : null,
            // The reply form sits below the last page; quote links lead there.
            'showReplyForm' => $canReply && $posts->onLastPage(),
            'replyUrl' => $thread->url(max(1, $posts->lastPage())),
            'quote' => $canReply && $posts->onLastPage() ? ($request->integer('zitat') ?: null) : null,
            'meta' => new PageMeta(
                title: $title,
                description: $teaser ?? "Thema im Forum {$forum->name}.",
                // Every page of a public thread is indexable, with itself as canonical URL.
                canonical: $public ? url($thread->url($posts->currentPage())) : null,
                index: $public,
                ogType: 'article',
                breadcrumbs: [
                    ['label' => 'Startseite', 'url' => '/'],
                    ['label' => 'Forum', 'url' => route('forum.index', [], false)],
                    ['label' => $forum->name, 'url' => route('forum.show', $forum, false)],
                    ['label' => $thread->title, 'url' => null],
                ],
            ),
        ]);
    }

    /**
     * Visible posts per author of this page, for the author column (one grouped query).
     *
     * @param  Collection<int, ForumPost>  $posts
     * @return array<int, int>
     */
    private function postCounts(Collection $posts): array
    {
        $ids = $posts->pluck('author_id')->filter()->unique()->values()->all();

        if ($ids === []) {
            return [];
        }

        return ForumPost::query()
            ->whereIn('author_id', $ids)
            ->where('is_hidden', false)
            ->selectRaw('author_id, COUNT(*) AS total')
            ->groupBy('author_id')
            ->pluck('total', 'author_id')
            ->map(fn ($total): int => (int) $total)
            ->all();
    }

    /** One view per session and thread; the counter never touches updated_at. */
    private function countView(Request $request, ForumThread $thread): void
    {
        $session = $request->session();
        $viewed = (array) $session->get(self::VIEWED_SESSION_KEY, []);

        if (in_array($thread->id, $viewed, true)) {
            return;
        }

        ForumThread::query()->whereKey($thread->id)->toBase()->increment('views');
        $session->push(self::VIEWED_SESSION_KEY, $thread->id);
        $thread->views++;
    }
}
