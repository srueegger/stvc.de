<?php

namespace App\Livewire\Forum;

use App\Community\Polls\PollRules;
use App\Forum\Actions\CreateThread;
use App\Livewire\Forum\Concerns\HasForumEditor;
use App\Models\Forum;
use App\Models\User;
use App\View\PageMeta;
use Filament\Actions\Contracts\HasActions;
use Filament\Schemas\Contracts\HasSchemas;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** /forum/{forum}/neues-thema: title, optional description and the first post. */
class NewThread extends Component implements HasActions, HasSchemas
{
    use HasForumEditor;

    #[Locked]
    public Forum $forum;

    public string $title = '';

    public string $description = '';

    /** The poll section is open (only in forums with polls). */
    public bool $withPoll = false;

    public string $pollQuestion = '';

    /** @var list<string> */
    public array $pollOptions = ['', ''];

    /** Index of the option that needs an absolute majority ('' for none; only with two options). */
    public string $pollMajority = '';

    public bool $pollVotersPublic = false;

    public function mount(Forum $forum): void
    {
        abort_unless($forum->isVisibleTo(Auth::user()), 404);
        $this->authorize('createThread', $forum);

        $this->forum = $forum;
        $this->form->fill();
    }

    public function create(CreateThread $create): void
    {
        /** @var User $user */
        $user = Auth::user();

        $poll = $this->withPoll
            ? ['question' => $this->pollQuestion, 'options' => $this->pollOptions, 'majority' => $this->pollMajority, 'voters_public' => $this->pollVotersPublic]
            : null;

        $thread = $this->runWrite(fn () => $create->handle($user, $this->forum, $this->title, $this->description, $this->editorHtml(), $poll));

        $this->redirect($thread->url());
    }

    public function togglePoll(): void
    {
        $this->withPoll = $this->forum->polls_allowed && ! $this->withPoll;
    }

    public function addPollOption(): void
    {
        if (count($this->pollOptions) < PollRules::OPTIONS_FORUM[1]) {
            $this->pollOptions[] = '';
            $this->pollMajority = '';
        }
    }

    public function removePollOption(int $index): void
    {
        if (count($this->pollOptions) <= PollRules::OPTIONS_FORUM[0] || ! array_key_exists($index, $this->pollOptions)) {
            return;
        }

        unset($this->pollOptions[$index]);
        $this->pollOptions = array_values($this->pollOptions);
        $this->resetErrorBag(['poll_options', 'poll_majority']);

        if (count($this->pollOptions) !== 2) {
            $this->pollMajority = '';
        }
    }

    public function updatedPollOptions(): void
    {
        if (count($this->pollOptions) !== 2) {
            $this->pollMajority = '';
        }
    }

    public function render(): View
    {
        return view('livewire.forum.new-thread')->layout('components.layouts.community', [
            'meta' => new PageMeta(
                title: 'Neues Thema in '.$this->forum->name,
                description: 'Eröffne ein neues Thema im Forum '.$this->forum->name.'.',
                index: false,
                breadcrumbs: [
                    ['label' => 'Startseite', 'url' => '/'],
                    ['label' => 'Forum', 'url' => route('forum.index', [], false)],
                    ['label' => $this->forum->name, 'url' => route('forum.show', $this->forum, false)],
                    ['label' => 'Neues Thema', 'url' => null],
                ],
            ),
        ]);
    }
}
