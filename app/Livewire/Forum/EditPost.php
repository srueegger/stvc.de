<?php

namespace App\Livewire\Forum;

use App\Forum\Actions\UpdatePost;
use App\Forum\Moderation\ModeratePost;
use App\Livewire\Forum\Concerns\HasForumEditor;
use App\Models\ForumPost;
use App\Models\ForumThread;
use App\Models\User;
use App\View\PageMeta;
use Filament\Actions\Contracts\HasActions;
use Filament\Schemas\Contracts\HasSchemas;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** /forum/beitrag/{post}/bearbeiten: the author edits the own post, a moderator of the forum any post. */
class EditPost extends Component implements HasActions, HasSchemas
{
    use HasForumEditor;

    #[Locked]
    public ForumPost $post;

    public function mount(ForumPost $post): void
    {
        $post->loadMissing('thread.forum');
        abort_unless(Gate::any(['update', 'moderate'], $post), 403);

        $this->post = $post;
        $this->form->fill(['body' => $post->body]);
    }

    public function save(UpdatePost $update, ModeratePost $moderate): void
    {
        /** @var User $user */
        $user = Auth::user();

        // The author's own edit stays a normal edit, also for moderators.
        $this->runWrite(fn () => $user->can('update', $this->post)
            ? $update->handle($user, $this->post, $this->editorHtml())
            : $moderate->handle($user, $this->post, $this->editorHtml()));

        $this->redirect($this->post->url());
    }

    public function render(): View
    {
        /** @var ForumThread $thread policy update: the thread exists */
        $thread = $this->post->thread;

        return view('livewire.forum.edit-post', ['thread' => $thread])->layout('components.layouts.community', [
            'meta' => new PageMeta(
                title: 'Beitrag bearbeiten',
                description: 'Bearbeite den Beitrag im Thema '.$thread->title.'.',
                index: false,
                breadcrumbs: [
                    ['label' => 'Startseite', 'url' => '/'],
                    ['label' => 'Forum', 'url' => route('forum.index', [], false)],
                    ['label' => $thread->forum->name, 'url' => route('forum.show', $thread->forum, false)],
                    ['label' => $thread->title, 'url' => $thread->url()],
                    ['label' => 'Beitrag bearbeiten', 'url' => null],
                ],
            ),
        ]);
    }
}
