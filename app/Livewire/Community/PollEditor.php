<?php

namespace App\Livewire\Community;

use App\Community\Polls\CommunityPolls;
use App\Community\Polls\PollRules;
use App\Models\Poll;
use App\Models\User;
use App\View\PageMeta;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * /umfragen/neu and /umfragen/{poll}/bearbeiten: question, 2 to 20 answers and "who voted" for a community
 * poll. A new poll is possible once per 7 days (otherwise the page names the next date); the author changes
 * a poll only while nobody has voted.
 */
class PollEditor extends Component
{
    #[Locked]
    public ?int $pollId = null;

    public string $question = '';

    /** @var list<string> */
    public array $options = ['', ''];

    public bool $votersPublic = false;

    public function mount(?int $poll = null): void
    {
        $viewer = $this->viewer();
        abort_if($viewer === null || ! $viewer->isVerifiedMember(), 403);

        if ($poll === null) {
            return;
        }

        $model = Poll::query()->with('options')->findOrFail($poll);
        abort_unless(Gate::allows('update', $model), 403);

        $this->pollId = $model->id;
        $this->question = $model->title;
        $this->options = $model->options->pluck('label')->all();
        $this->votersPublic = $model->voters_public;
    }

    public function addOption(): void
    {
        if (count($this->options) < PollRules::OPTIONS_COMMUNITY[1]) {
            $this->options[] = '';
        }
    }

    public function removeOption(int $index): void
    {
        if (count($this->options) <= PollRules::OPTIONS_COMMUNITY[0] || ! array_key_exists($index, $this->options)) {
            return;
        }

        unset($this->options[$index]);
        $this->options = array_values($this->options);
        $this->resetErrorBag(['poll_options']);
    }

    public function save(CommunityPolls $polls): void
    {
        $viewer = $this->viewer();
        abort_if($viewer === null, 403);

        $this->resetErrorBag();

        if ($this->pollId === null) {
            $poll = $polls->create($viewer, $this->question, $this->options, $this->votersPublic);
        } else {
            $poll = $polls->update($viewer, Poll::query()->findOrFail($this->pollId), $this->question, $this->options, $this->votersPublic);
        }

        $this->redirect($poll->url());
    }

    public function render(): View
    {
        $viewer = $this->viewer();
        $editing = $this->pollId !== null;

        return view('livewire.community.poll-editor', [
            'editing' => $editing,
            'next' => ! $editing && $viewer !== null ? app(CommunityPolls::class)->nextAllowedAt($viewer) : null,
            'optionMin' => PollRules::OPTIONS_COMMUNITY[0],
            'optionMax' => PollRules::OPTIONS_COMMUNITY[1],
        ])->layout('components.layouts.community', [
            'meta' => new PageMeta(
                title: $editing ? 'Umfrage bearbeiten' : 'Neue Umfrage',
                description: 'Stelle der STVC-Community eine Frage.',
                index: false,
                breadcrumbs: [
                    ['label' => 'Startseite', 'url' => '/'],
                    ['label' => 'Umfragen', 'url' => route('polls.index', [], false)],
                    ['label' => $editing ? 'Umfrage bearbeiten' : 'Neue Umfrage', 'url' => null],
                ],
            ),
        ]);
    }

    private function viewer(): ?User
    {
        /** @var User|null $viewer */
        $viewer = Auth::user();

        return $viewer;
    }
}
