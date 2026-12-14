<?php

namespace App\Http\Controllers\Site;

use App\Community\Polls\CommunityPolls;
use App\Models\Poll;
use App\Models\User;
use App\View\PageMeta;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\EncodedParameter;
use Illuminate\Validation\ValidationException;

/**
 * Community polls: the current poll of every member (index), one poll with its comments (show; forum polls
 * lead to their thread), the poll archive of a member and the deletion of a poll.
 */
class PollController
{
    public function index(Request $request): View
    {
        /** @var User|null $viewer */
        $viewer = $request->user();

        $polls = Poll::query()
            ->listed()
            ->with('author.media')
            ->withCount('comments')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate((int) config('stvc.points.page_sizes.polls'))
            ->onEachSide(1);

        abort_if($polls->currentPage() > max(1, $polls->lastPage()), 404);

        return view('site.polls.index', [
            'polls' => $polls,
            'canCreate' => $viewer?->can('create', Poll::class) ?? false,
            'next' => $viewer?->isVerifiedMember() ? app(CommunityPolls::class)->nextAllowedAt($viewer) : null,
            'viewer' => $viewer,
            'meta' => new PageMeta(
                title: 'Umfragen',
                description: 'Die Umfragen der STVC-Community: Jedes Mitglied stellt eine Frage, alle stimmen ab und kommentieren.',
                index: $polls->currentPage() === 1,
                breadcrumbs: [
                    ['label' => 'Startseite', 'url' => '/'],
                    ['label' => 'Umfragen', 'url' => null],
                ],
            ),
        ]);
    }

    public function show(Request $request, Poll $poll): View|RedirectResponse
    {
        if ($poll->isForumPoll()) {
            $thread = $poll->thread;
            abort_if($thread === null || $thread->trashed(), 404);

            return redirect()->to($thread->url(), 301);
        }

        /** @var User|null $viewer */
        $viewer = $request->user();
        $poll->load('author.media');
        $open = $poll->isOpen();
        $author = $poll->author;

        return view('site.polls.show', [
            'poll' => $poll,
            'open' => $open,
            // The poll that replaced this one, for the notice on an archived poll.
            'current' => $open || $poll->user_id === null ? null : Poll::query()->whereNull('thread_id')->where('user_id', $poll->user_id)->latest('created_at')->latest('id')->first(),
            'canUpdate' => $viewer?->can('update', $poll) ?? false,
            'canDelete' => $viewer?->can('delete', $poll) ?? false,
            'meta' => new PageMeta(
                title: $poll->title,
                description: 'Umfrage von '.$poll->authorLabel().' in der STVC-Community.',
                // Only current polls of known members are worth indexing.
                index: $open && $author !== null && $author->hasPublicProfile() && ! $poll->author_hidden,
                breadcrumbs: [
                    ['label' => 'Startseite', 'url' => '/'],
                    ['label' => 'Umfragen', 'url' => route('polls.index', [], false)],
                    ['label' => $poll->title, 'url' => null],
                ],
            ),
        ]);
    }

    public function destroy(Request $request, CommunityPolls $polls, Poll $poll): RedirectResponse
    {
        /** @var User $viewer member middleware */
        $viewer = $request->user();

        abort_if($poll->isForumPoll(), 404);

        try {
            $polls->delete($viewer, $poll);
        } catch (ValidationException $e) {
            // A vote came in meanwhile.
            return redirect()->to($poll->url())->with('status', $e->getMessage());
        }

        return redirect()->to(route('polls.index', [], false))->with('status', 'Die Umfrage ist gelöscht.');
    }

    /** All polls of a member, newest first. Closed profiles (unreclaimed legacy accounts) have none: 404. */
    public function archive(string $nickname): View|RedirectResponse
    {
        $owner = User::findByNickname($nickname);

        abort_if($owner === null || $owner->isLegacyUnclaimed(), 404);

        if ($owner->name !== $nickname) {
            return redirect()->to(route('members.polls', ['nickname' => new EncodedParameter(rawurlencode($owner->name))], false), 301);
        }

        $polls = Poll::query()
            ->whereNull('thread_id')
            ->where('user_id', $owner->id)
            ->where('author_hidden', false)
            ->withCount('comments')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate((int) config('stvc.points.page_sizes.polls'))
            ->onEachSide(1);

        abort_if($polls->currentPage() > max(1, $polls->lastPage()), 404);

        return view('site.polls.archive', [
            'owner' => $owner,
            'polls' => $polls,
            'currentId' => $polls->currentPage() === 1 ? $polls->first()?->id : null,
            'meta' => new PageMeta(
                title: "Umfragen von {$owner->name}",
                description: "Alle Umfragen von {$owner->name} in der STVC-Community.",
                index: false,
                breadcrumbs: [
                    ['label' => 'Startseite', 'url' => '/'],
                    ['label' => 'Mitglieder', 'url' => route('members.index', [], false)],
                    ['label' => $owner->name, 'url' => (string) $owner->profileUrl()],
                    ['label' => 'Umfragen', 'url' => null],
                ],
            ),
        ]);
    }
}
