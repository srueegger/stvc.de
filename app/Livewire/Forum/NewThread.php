<?php

namespace App\Livewire\Forum;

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

        $thread = $this->runWrite(fn () => $create->handle($user, $this->forum, $this->title, $this->description, $this->editorHtml()));

        $this->redirect($thread->url());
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
