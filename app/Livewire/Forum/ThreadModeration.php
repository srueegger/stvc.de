<?php

namespace App\Livewire\Forum;

use App\Forum\Moderation\CloseThread;
use App\Forum\Moderation\DeletePost;
use App\Forum\Moderation\DeleteThread;
use App\Forum\Moderation\HidePost;
use App\Forum\Moderation\MergePosts;
use App\Forum\Moderation\MergeThreads;
use App\Forum\Moderation\MoveThread;
use App\Forum\Moderation\PinThread;
use App\Forum\Moderation\RenameThread;
use App\Forum\Moderation\WarnMember;
use App\Models\Forum;
use App\Models\ForumPost;
use App\Models\ForumThread;
use App\Models\MemberWarning;
use App\Models\User;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Menu "Moderation" on a thread page, for moderators of its forum. Without $post: actions on
 * the thread and merging the posts selected on the page; with $post: actions on that post.
 * Every action asks for confirmation and reloads the page (or leads where the content went).
 */
class ThreadModeration extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions, InteractsWithSchemas;

    #[Locked]
    public ForumThread $thread;

    #[Locked]
    public ?ForumPost $post = null;

    /** Whether $post opens the thread: it can be neither hidden nor deleted on its own. */
    #[Locked]
    public bool $first = false;

    /** @param  bool|null  $first  known by the thread page; null: looked up */
    public function mount(ForumThread $thread, ?ForumPost $post = null, ?bool $first = null): void
    {
        $this->authorize('moderate', $thread);
        abort_if($post !== null && $post->thread_id !== $thread->id, 404);

        $this->thread = $thread;
        $this->post = $post;
        $this->first = $post !== null && ($first ?? $thread->firstPost()?->is($post) ?? false);
    }

    public function closeThreadAction(): Action
    {
        return $this->threadAction('closeThread', 'Thema schliessen')
            ->visible(fn (): bool => ! $this->thread->is_closed)
            ->modalDescription('Danach können nur noch Moderatoren antworten.')
            ->action(fn () => $this->finish(fn (User $user) => app(CloseThread::class)->handle($user, $this->thread, true), $this->thread->url()));
    }

    public function openThreadAction(): Action
    {
        return $this->threadAction('openThread', 'Thema öffnen')
            ->visible(fn (): bool => $this->thread->is_closed)
            ->modalDescription('Danach können wieder alle Mitglieder antworten.')
            ->action(fn () => $this->finish(fn (User $user) => app(CloseThread::class)->handle($user, $this->thread, false), $this->thread->url()));
    }

    public function pinThreadAction(): Action
    {
        return $this->threadAction('pinThread', 'Thema anpinnen')
            ->visible(fn (): bool => ! $this->thread->is_pinned)
            ->modalDescription('Das Thema steht dann oben im Forum.')
            ->action(fn () => $this->finish(fn (User $user) => app(PinThread::class)->handle($user, $this->thread, true), $this->thread->url()));
    }

    public function unpinThreadAction(): Action
    {
        return $this->threadAction('unpinThread', 'Thema lösen')
            ->visible(fn (): bool => $this->thread->is_pinned)
            ->modalDescription('Das Thema steht dann wieder nach dem letzten Beitrag sortiert im Forum.')
            ->action(fn () => $this->finish(fn (User $user) => app(PinThread::class)->handle($user, $this->thread, false), $this->thread->url()));
    }

    public function renameThreadAction(): Action
    {
        return $this->threadAction('renameThread', 'Thema umbenennen')
            ->requiresConfirmation(false)
            ->modalSubmitActionLabel('Speichern')
            ->fillForm(fn (): array => ['title' => $this->thread->title, 'description' => $this->thread->description])
            ->schema([
                TextInput::make('title')->label('Titel')->required()->maxLength(120),
                TextInput::make('description')->label('Beschreibung (optional)')->maxLength(255),
            ])
            ->action(fn (array $data) => $this->finish(
                fn (User $user) => app(RenameThread::class)->handle($user, $this->thread, (string) $data['title'], $data['description'] ?? null),
                fn (): string => $this->thread->url(),
                ['title' => 'title', 'description' => 'description'],
            ));
    }

    public function moveThreadAction(): Action
    {
        return $this->threadAction('moveThread', 'Thema verschieben')
            ->requiresConfirmation(false)
            ->modalSubmitActionLabel('Verschieben')
            ->schema([
                Select::make('forum')
                    ->label('In das Forum')
                    ->native()
                    ->placeholder('Forum wählen')
                    ->required()
                    ->options(fn (): array => $this->moveTargets()),
            ])
            ->action(function (array $data): void {
                $target = Forum::query()->find((int) $data['forum']);

                if ($target === null || Gate::denies('moderate', $target)) {
                    throw ValidationException::withMessages(['mountedActions.0.data.forum' => 'Wähle ein Forum, das du moderierst.']);
                }

                $this->finish(fn (User $user) => app(MoveThread::class)->handle($user, $this->thread, $target), $this->thread->url(), ['forum' => 'forum']);
            });
    }

    public function mergeThreadsAction(): Action
    {
        return $this->threadAction('mergeThreads', 'Mit anderem Thema zusammenfügen')
            ->requiresConfirmation(false)
            ->modalDescription('Alle Beiträge wandern in das Zielthema, nach Zeit geordnet. Dieses Thema leitet danach dorthin weiter.')
            ->modalSubmitActionLabel('Zusammenfügen')
            ->schema([
                TextInput::make('target')
                    ->label('Zielthema (Nummer oder Adresse)')
                    ->required(),
            ])
            ->action(fn (array $data) => $this->finish(
                function (User $user) use ($data): void {
                    $target = app(MergeThreads::class)->handle($user, $this->thread, (string) $data['target']);
                    $this->redirect($target->url());
                },
                null,
                ['target' => 'target'],
            ));
    }

    public function deleteThreadAction(): Action
    {
        return $this->threadAction('deleteThread', 'Thema löschen')
            ->modalDescription('Das Thema und alle Beiträge werden gelöscht. Die Punkte der Beiträge werden abgezogen.')
            ->action(fn () => $this->finish(
                fn (User $user) => app(DeleteThread::class)->handle($user, $this->thread),
                route('forum.show', $this->thread->forum, false),
                status: 'Das Thema ist gelöscht.',
            ));
    }

    /** Started from the page with the selected post ids as argument "posts". */
    public function mergePostsAction(): Action
    {
        return Action::make('mergePosts')
            ->label('Ausgewählte zusammenfügen')
            ->visible(fn (): bool => $this->post === null)
            ->requiresConfirmation()
            ->modalHeading('Beiträge zusammenfügen')
            ->modalDescription(fn (array $arguments): string => $this->mergeProblem($arguments)
                ?? 'Die Beiträge werden zum ältesten zusammengefügt, nach Zeit geordnet. Punkte werden nicht abgezogen.')
            ->modalSubmitActionLabel('Zusammenfügen')
            ->modalSubmitAction(fn (Action $action, array $arguments): Action|false => $this->mergeProblem($arguments) === null ? $action : false)
            ->action(function (array $arguments): void {
                if ($this->mergeProblem($arguments) !== null) {
                    return;
                }

                $this->finish(
                    function (User $user) use ($arguments): void {
                        $keeper = app(MergePosts::class)->handle($user, $this->thread, (array) $arguments['posts']);
                        $this->redirect($keeper->url());
                    },
                    null,
                );
            });
    }

    public function editPostAction(): Action
    {
        return $this->postAction('editPost', 'Bearbeiten')
            ->url(fn (): string => route('forum.posts.edit', $this->post, false));
    }

    public function hidePostAction(): Action
    {
        return $this->postAction('hidePost', 'Ausblenden')
            ->visible(fn (): bool => $this->post !== null && ! $this->first && ! $this->post->is_hidden)
            ->requiresConfirmation()
            ->modalHeading('Beitrag ausblenden')
            ->modalDescription('Nur Moderatoren sehen den Beitrag dann noch.')
            ->action(fn () => $this->finish(fn (User $user) => app(HidePost::class)->handle($user, $this->currentPost(), true), $this->currentPost()->url()));
    }

    public function unhidePostAction(): Action
    {
        return $this->postAction('unhidePost', 'Einblenden')
            ->visible(fn (): bool => $this->post !== null && $this->post->is_hidden)
            ->requiresConfirmation()
            ->modalHeading('Beitrag einblenden')
            ->modalDescription('Alle, die das Forum sehen, sehen den Beitrag dann wieder.')
            ->action(fn () => $this->finish(fn (User $user) => app(HidePost::class)->handle($user, $this->currentPost(), false), $this->currentPost()->url()));
    }

    public function deletePostAction(): Action
    {
        return $this->postAction('deletePost', 'Löschen')
            ->visible(fn (): bool => $this->post !== null && ! $this->first)
            ->requiresConfirmation()
            ->modalHeading('Beitrag löschen')
            ->modalDescription('Der Beitrag wird gelöscht, seine Punkte werden abgezogen.')
            ->action(function (): void {
                $post = $this->currentPost();
                // Back to the post before it (the first post is never deleted on its own).
                $previous = $this->thread->posts()
                    ->where(fn ($q) => $q
                        ->where('created_at', '<', $post->created_at)
                        ->orWhere(fn ($q) => $q->where('created_at', $post->created_at)->where('id', '<', $post->id)))
                    ->orderByDesc('created_at')->orderByDesc('id')
                    ->first();

                $this->finish(
                    fn (User $user) => app(DeletePost::class)->handle($user, $post),
                    $previous?->url() ?? $this->thread->url(),
                    status: 'Der Beitrag ist gelöscht.',
                );
            });
    }

    public function warnAuthorAction(): Action
    {
        return $this->postAction('warnAuthor', 'Verwarnen')
            ->visible(fn (): bool => $this->post !== null && $this->warnable($this->post))
            ->modalHeading('Mitglied verwarnen')
            ->modalDescription(fn (): string => 'Die Verwarnung sieht nur '.$this->currentPost()->authorLabel().' im eigenen Konto, dazu die Admins.')
            ->modalSubmitActionLabel('Verwarnen')
            ->schema([
                Select::make('level')
                    ->label('Stufe')
                    ->native()
                    ->placeholder('Stufe wählen')
                    ->required()
                    ->options(array_combine(
                        range(MemberWarning::MIN_LEVEL, MemberWarning::MAX_LEVEL),
                        array_map(fn (int $level): string => "Stufe {$level}", range(MemberWarning::MIN_LEVEL, MemberWarning::MAX_LEVEL)),
                    )),
                Textarea::make('reason')
                    ->label('Grund')
                    ->required()
                    ->maxLength(255)
                    ->rows(3),
            ])
            ->action(fn (array $data) => $this->finish(
                fn (User $user) => app(WarnMember::class)->handle($user, $this->currentPost(), $data['level'] ?? null, $data['reason'] ?? null),
                $this->currentPost()->url(),
                ['level' => 'level', 'reason' => 'reason', 'post' => 'reason'],
                status: 'Die Verwarnung ist gespeichert.',
            ));
    }

    public function render(): View
    {
        return view('livewire.forum.thread-moderation');
    }

    private function threadAction(string $name, string $label): Action
    {
        return Action::make($name)
            ->label($label)
            ->visible(fn (): bool => $this->post === null)
            ->requiresConfirmation()
            ->modalHeading($label);
    }

    private function postAction(string $name, string $label): Action
    {
        return Action::make($name)
            ->label($label)
            ->visible(fn (): bool => $this->post !== null);
    }

    /** Authors with an account (not anonymized), not the moderator. */
    private function warnable(ForumPost $post): bool
    {
        $author = $post->author;

        return $author !== null && ! $author->isAnonymized() && $author->id !== Auth::id();
    }

    private function currentPost(): ForumPost
    {
        abort_if($this->post === null, 404);

        return $this->post;
    }

    /** @param  array<string, mixed>  $arguments */
    private function mergeProblem(array $arguments): ?string
    {
        return app(MergePosts::class)->problem($this->thread, (array) ($arguments['posts'] ?? []));
    }

    /**
     * Forums the thread can move to: visible, moderated by the viewer, not the current one.
     *
     * @return array<string, array<int, string>> forum names by category
     */
    private function moveTargets(): array
    {
        /** @var User $user */
        $user = Auth::user();

        return Forum::query()
            ->visibleTo($user)
            ->whereKeyNot($this->thread->forum_id)
            ->with('category')
            ->join('forum_categories', 'forum_categories.id', '=', 'forums.category_id')
            ->orderBy('forum_categories.position')->orderBy('forums.position')->orderBy('forums.name')
            ->select('forums.*')
            ->get()
            ->filter(fn (Forum $forum): bool => $forum->isModeratedBy($user))
            ->groupBy(fn (Forum $forum): string => $forum->category->name)
            ->map(fn ($forums): array => $forums->mapWithKeys(fn (Forum $forum): array => [$forum->id => $forum->name])->all())
            ->all();
    }

    /**
     * Runs a moderation action as the signed-in member and redirects. Validation errors of the
     * action appear at the form fields named in $fields (error key => field).
     *
     * @param  callable(User): mixed  $run
     * @param  string|(Closure(): string)|null  $redirect  null: $run redirects itself
     * @param  array<string, string>  $fields
     */
    private function finish(callable $run, string|Closure|null $redirect, array $fields = [], ?string $status = null): void
    {
        /** @var User $user */
        $user = Auth::user();

        try {
            $run($user);
        } catch (ValidationException $e) {
            $messages = [];

            foreach ($e->errors() as $key => $keyMessages) {
                $messages[isset($fields[$key]) ? 'mountedActions.0.data.'.$fields[$key] : $key] = $keyMessages;
            }

            throw ValidationException::withMessages($messages);
        }

        if ($status !== null) {
            session()->flash('status', $status);
        }

        if ($redirect !== null) {
            $this->redirect($redirect instanceof Closure ? $redirect() : $redirect);
        }
    }
}
