{{-- Kommentare einer Community-Umfrage. Klartext: escaped ausgegeben, Zeilenumbrüche über whitespace-pre-line. --}}
<section class="forum-panel" aria-labelledby="poll-comments-heading-{{ $poll->id }}" data-test="poll-comments">
    <h2 id="poll-comments-heading-{{ $poll->id }}" class="forum-panel-head">
        <x-heroicon-o-chat-bubble-left-right aria-hidden="true" class="size-6" />
        Kommentare <span class="font-normal text-muted" data-test="poll-comment-count">({{ \App\View\ForumFormat::count($comments->total()) }})</span>
    </h2>

    <div class="rating-body">
        @if ($comments->isEmpty())
            <p class="m-0 text-muted" data-test="poll-comments-empty">Noch keine Kommentare.</p>
        @else
            <ul class="rating-list" data-test="poll-comment-list">
                @foreach ($comments as $comment)
                    @php($name = $comment->user?->displayName() ?? $comment->author_name ?? \App\Models\User::ANONYMIZED_NAME)
                    <li class="rating-item" wire:key="poll-comment-{{ $comment->id }}" data-test="poll-comment">
                        <x-forum.avatar :user="$comment->user" :label="$name" :size="40" />
                        <div class="rating-item-main">
                            <p class="rating-item-head">
                                <span class="font-semibold"><x-forum.author-name :url="$comment->user?->hasPublicProfile() ? $comment->user->profileUrl() : null" :label="$name" /></span>
                                <span class="text-sm text-muted"><time datetime="{{ $comment->created_at->toIso8601String() }}" title="{{ \App\View\ForumFormat::full($comment->created_at) }}">{{ \App\View\ForumFormat::when($comment->created_at) }}</time></span>
                            </p>
                            <p class="rating-opinion" data-test="poll-comment-body">{{ $comment->body }}</p>
                            @if ($viewer !== null && ($canModerate || ($comment->user_id !== null && $comment->user_id === $viewer->id && $canComment)))
                                @if ($deleting === $comment->id)
                                    <div class="friends-confirm" role="alertdialog" aria-labelledby="poll-comment-delete-title-{{ $comment->id }}" data-test="poll-comment-delete-confirm">
                                        <p id="poll-comment-delete-title-{{ $comment->id }}" class="m-0 font-semibold">Diesen Kommentar wirklich löschen?</p>
                                        <div class="friends-buttons">
                                            <button type="button" class="button-primary" wire:click="delete({{ $comment->id }})" wire:loading.attr="disabled" data-test="poll-comment-delete-yes" autofocus>Wirklich löschen</button>
                                            <button type="button" class="button-ghost" wire:click="abortDelete" data-test="poll-comment-delete-no">Abbrechen</button>
                                        </div>
                                    </div>
                                @else
                                    <div class="friends-buttons">
                                        <button type="button" class="button-ghost" wire:click="confirmDelete({{ $comment->id }})" data-test="poll-comment-delete"><x-heroicon-o-trash aria-hidden="true" class="size-5" />Löschen</button>
                                    </div>
                                @endif
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>

            {{ $comments->links() }}
        @endif

        @if (! $open)
            <p class="m-0 text-muted" data-test="poll-comments-closed">Zu einer archivierten Umfrage lässt sich nicht mehr kommentieren.</p>
        @elseif ($canComment)
            <form wire:submit="save" class="rating-form" novalidate data-test="poll-comment-form">
                <h3 class="m-0 text-xl">Kommentar schreiben</h3>

                @error('comment')
                    <p class="m-0 font-semibold text-accent" role="alert" data-test="poll-comment-error">{{ $message }}</p>
                @enderror

                <div class="grid gap-1">
                    <label for="poll-comment-body" class="font-semibold text-text2">Dein Kommentar</label>
                    <textarea id="poll-comment-body" wire:model="body" rows="4" maxlength="{{ $max }}" class="field py-2" required
                        aria-describedby="poll-comment-hint @error('body') poll-comment-body-error @enderror" @error('body') aria-invalid="true" @enderror data-test="poll-comment-input"></textarea>
                    <p id="poll-comment-hint" class="m-0 text-sm text-muted">Klartext, höchstens {{ \App\View\ForumFormat::count($max) }} Zeichen.</p>
                    @error('body')
                        <p id="poll-comment-body-error" class="m-0 text-sm font-semibold text-accent" role="alert">{{ $message }}</p>
                    @enderror
                </div>

                <div class="friends-buttons items-center">
                    <button type="submit" class="button-primary" wire:loading.attr="disabled" data-test="poll-comment-submit">Kommentar senden</button>
                </div>
            </form>
        @elseif ($viewer === null)
            <p class="m-0 text-muted" data-test="poll-comments-guest"><a href="{{ route('login', [], false) }}" class="font-semibold">Melde dich an</a>, um zu kommentieren.</p>
        @else
            <p class="m-0 text-muted" data-test="poll-comments-unverified">Bestätige deine E-Mail-Adresse, um zu kommentieren.</p>
        @endif
    </div>
</section>
