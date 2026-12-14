<?php

namespace App\Livewire\Community;

use App\Community\Polls\CastVote;
use App\Models\Poll;
use App\Models\PollOption;
use App\Models\PollVote;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * One poll, for forum threads and community polls alike: radio group with "Abstimmen"; results as
 * bars with percent and count (percent = votes of the option / all votes, E9) after the member's
 * vote, after the end or on request; optional list of voters.
 */
class PollBox extends Component
{
    #[Locked]
    public Poll $poll;

    /** Id of the chosen option (radio group). */
    public string $choice = '';

    public bool $results = false;

    public bool $voters = false;

    public function mount(Poll $poll): void
    {
        $this->poll = $poll;
    }

    public function vote(CastVote $castVote): void
    {
        $viewer = $this->viewer();
        abort_if($viewer === null, 403);

        $this->resetErrorBag();

        $option = ctype_digit($this->choice) ? PollOption::query()->find((int) $this->choice) : null;

        if ($option === null) {
            $this->addError('choice', 'Wähle eine Antwort.');

            return;
        }

        $castVote->handle($viewer, $this->poll, $option);

        $this->choice = '';
    }

    public function showResults(): void
    {
        $this->results = true;
    }

    public function toggleVoters(): void
    {
        $this->voters = $this->poll->voters_public && ! $this->voters;
    }

    public function render(): View
    {
        // Counters change with every vote: reload the row (the view receives the property, not a copy).
        $poll = $this->poll->refresh();
        $viewer = $this->viewer();
        $options = $poll->options()->get();
        $own = $viewer === null ? null : PollVote::query()->where('poll_id', $poll->id)->where('user_id', $viewer->id)->first();
        $open = $poll->isOpen();

        $canVote = $open && $own === null && $viewer !== null && $viewer->isVerifiedMember() && $poll->user_id !== $viewer->id;

        return view('livewire.community.poll-box', [
            'poll' => $poll,
            'options' => $options,
            'open' => $open,
            'ownOptionId' => $own?->option_id,
            'canVote' => $canVote,
            'viewer' => $viewer,
            'isAuthor' => $viewer !== null && $poll->user_id === $viewer->id,
            'showResults' => $own !== null || ! $open || $this->results,
            'voterList' => $this->voters && $poll->voters_public ? $this->voterList($poll) : null,
        ]);
    }

    /** @return Collection<int, PollVote> */
    private function voterList(Poll $poll): Collection
    {
        return PollVote::query()->where('poll_id', $poll->id)->with('user.media')->orderBy('created_at')->orderBy('id')->get();
    }

    private function viewer(): ?User
    {
        /** @var User|null $viewer */
        $viewer = Auth::user();

        return $viewer;
    }
}
