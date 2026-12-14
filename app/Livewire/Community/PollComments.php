<?php

namespace App\Livewire\Community;

use App\Community\Polls\PollCommenting;
use App\Models\Poll;
use App\Models\PollComment;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Comments below a community poll: plain text, oldest first, 20 per page (?kommentare=). Confirmed members
 * write on the current poll only; the author, admins and global moderators delete (after a confirmation).
 */
class PollComments extends Component
{
    use WithPagination;

    public const PAGE_NAME = 'kommentare';

    #[Locked]
    public Poll $poll;

    public string $body = '';

    #[Locked]
    public ?int $deleting = null;

    public function mount(Poll $poll): void
    {
        $this->poll = $poll;
    }

    public function paginationView(): string
    {
        return 'pagination.site-livewire';
    }

    public function save(PollCommenting $commenting): void
    {
        $viewer = $this->viewer();
        abort_unless($viewer?->isVerifiedMember(), 403);

        $this->resetErrorBag();

        $commenting->add($viewer, $this->poll->refresh(), $this->body);

        $this->body = '';
        // The new comment is the newest: show the last page.
        $this->setPage(max(1, (int) ceil($this->poll->comments()->count() / $this->perPage())), self::PAGE_NAME);
    }

    public function confirmDelete(int $comment): void
    {
        $model = $this->find($comment);
        abort_if($model === null || $this->viewer()?->cannot('delete', $model), 403);

        $this->deleting = $model->id;
    }

    public function abortDelete(): void
    {
        $this->deleting = null;
    }

    public function delete(int $comment, PollCommenting $commenting): void
    {
        $viewer = $this->viewer();
        abort_if($viewer === null, 403);

        $this->deleting = null;
        $model = $this->find($comment);

        // Gone already (second moderator, stale page) or of another poll: nothing to do.
        if ($model !== null) {
            $commenting->delete($viewer, $model);
        }
    }

    public function render(): View
    {
        $viewer = $this->viewer();
        $poll = $this->poll->refresh();
        $comments = $this->comments();

        // The last comment of the last page was deleted: back to the page before.
        if ($comments->isEmpty() && $comments->currentPage() > 1) {
            $this->setPage($comments->lastPage(), self::PAGE_NAME);
            $comments = $this->comments();
        }

        return view('livewire.community.poll-comments', [
            'comments' => $comments,
            'viewer' => $viewer,
            'open' => ! $poll->isForumPoll() && $poll->isOpen(),
            'canComment' => $viewer !== null && $viewer->isVerifiedMember(),
            'canModerate' => $viewer !== null && ($viewer->isForumAdmin() || $viewer->isGlobalForumModerator()),
            'max' => PollCommenting::BODY_MAX,
        ]);
    }

    private function find(int $id): ?PollComment
    {
        return PollComment::query()->where('poll_id', $this->poll->id)->find($id);
    }

    /** @return LengthAwarePaginator<int, PollComment> */
    private function comments(): LengthAwarePaginator
    {
        return PollComment::query()
            ->where('poll_id', $this->poll->id)
            ->with('user.media')
            ->orderBy('created_at')
            ->orderBy('id')
            ->paginate($this->perPage(), pageName: self::PAGE_NAME);
    }

    private function perPage(): int
    {
        return (int) config('stvc.points.page_sizes.comments');
    }

    private function viewer(): ?User
    {
        /** @var User|null $viewer */
        $viewer = Auth::user();

        return $viewer;
    }
}
