<?php

namespace App\Http\Controllers\Site\Forum;

use App\Forum\Actions\CreateThread;
use App\Forum\ThreadReads;
use App\Models\ForumSubscription;
use App\Models\ForumThread;
use App\Models\User;
use App\View\PageMeta;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Subscriptions of a member: list, subscribe, end, "mark all as read" and the mail link. */
class SubscriptionController
{
    public const SUBSCRIBED_MESSAGE = 'Du hast das Thema abonniert.';

    public const UNSUBSCRIBED_MESSAGE = 'Dein Abo für dieses Thema ist beendet.';

    public const ALL_READ_MESSAGE = 'Alle Themen sind als gelesen markiert.';

    /** Subscribed threads, unread first. */
    public function index(Request $request, ThreadReads $reads): View
    {
        $threads = $reads->subscribedThreads($this->user($request))
            ->with(['author', 'lastPost.author.media'])
            ->withExists('poll')
            ->paginate((int) config('stvc.forum.threads_per_page'))
            ->onEachSide(1);

        abort_if($threads->currentPage() > max(1, $threads->lastPage()), 404);

        return view('site.forum.subscriptions', [
            'threads' => $threads,
            'meta' => new PageMeta(
                title: 'Meine Abos',
                description: 'Die Themen im Forum, die du abonniert hast.',
                index: false,
                breadcrumbs: [
                    ['label' => 'Startseite', 'url' => '/'],
                    ['label' => 'Forum', 'url' => route('forum.index', [], false)],
                    ['label' => 'Meine Abos', 'url' => null],
                ],
            ),
        ]);
    }

    public function store(Request $request, ForumThread $thread): RedirectResponse
    {
        $user = $this->user($request);
        $this->ensureVisible($thread, $user);

        CreateThread::subscribe($user, $thread);

        return redirect()->to($thread->url())->with('status', self::SUBSCRIBED_MESSAGE);
    }

    public function destroy(Request $request, ForumThread $thread): RedirectResponse
    {
        $user = $this->user($request);
        $this->ensureVisible($thread, $user);

        ForumSubscription::query()->where('user_id', $user->id)->where('thread_id', $thread->id)->delete();

        return redirect()->to($thread->url())->with('status', self::UNSUBSCRIBED_MESSAGE);
    }

    /** Everything up to now counts as read. */
    public function readAll(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        $user->forceFill(['forum_marked_read_at' => now()])->saveQuietly();

        return redirect()->to(route('forum.index', [], false))->with('status', self::ALL_READ_MESSAGE);
    }

    /**
     * Signed link of the reply mail: no more mails for this subscription, without login. The id
     * is resolved here (after the signature check); a subscription ended since then needs nothing.
     */
    public function unsubscribe(string $subscription): View
    {
        ForumSubscription::query()->whereKey((int) $subscription)->update(['notify_by_email' => false]);

        return view('site.forum.unsubscribed', [
            'meta' => new PageMeta(
                title: 'Benachrichtigung abbestellt',
                description: 'Du bekommst zu diesem Thema keine E-Mails mehr.',
                index: false,
            ),
        ]);
    }

    /** Listed threads in forums the member sees; everything else does not exist for them. */
    private function ensureVisible(ForumThread $thread, User $user): void
    {
        abort_if($thread->merged_into_id !== null || ! $thread->forum->isVisibleTo($user), 404);
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
