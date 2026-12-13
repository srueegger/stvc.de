<?php

namespace App\Livewire\Forum;

use App\Forum\Actions\CreateReply;
use App\Livewire\Forum\Concerns\HasForumEditor;
use App\Models\ForumPost;
use App\Models\ForumThread;
use App\Models\User;
use Filament\Actions\Contracts\HasActions;
use Filament\Schemas\Contracts\HasSchemas;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Reply form below the last page of a thread; ?zitat={post} starts it with a quote. */
class ReplyForm extends Component implements HasActions, HasSchemas
{
    use HasForumEditor;

    #[Locked]
    public ForumThread $thread;

    public function mount(ForumThread $thread, ?int $quote = null): void
    {
        $this->authorize('reply', $thread);

        $this->thread = $thread;
        $this->form->fill();

        // From a link (?zitat=): a post that cannot be quoted (any more) leaves the form empty.
        $post = $quote === null ? null : $this->findPost($quote);

        if ($post !== null && Gate::allows('quote', $post)) {
            $this->fillQuote($post);
        }
    }

    /** Puts a quote of a post of this thread the member sees into the form (replaces its content). */
    public function quote(int $postId): void
    {
        $post = $this->findPost($postId);

        abort_if($post === null, 404);
        $this->authorize('quote', $post);

        $this->fillQuote($post);
    }

    public function reply(CreateReply $create): void
    {
        /** @var User $user */
        $user = Auth::user();

        $post = $this->runWrite(fn () => $create->handle($user, $this->thread, $this->editorHtml()));

        $this->redirect($post->url());
    }

    /**
     * Only posts of this thread: quoting checks reply on the post's thread, so a post of
     * another thread (maybe of a forum others do not see) must never get here.
     */
    private function findPost(int $id): ?ForumPost
    {
        return ForumPost::query()->with(['author', 'thread.forum'])->where('thread_id', $this->thread->id)->find($id);
    }

    private function fillQuote(ForumPost $post): void
    {
        $this->form->fill([
            'body' => '<blockquote><p><strong>'.e($post->authorLabel()).' schrieb:</strong></p>'.$post->body.'</blockquote><p></p>',
        ]);
    }

    public function render(): View
    {
        return view('livewire.forum.reply-form');
    }
}
