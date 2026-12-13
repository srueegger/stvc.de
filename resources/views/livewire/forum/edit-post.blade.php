<div class="flex flex-col gap-8">
    @include('site.forum.partials.editor-assets')

    <header class="forum-head">
        <div class="flex min-w-0 flex-col gap-1">
            <h1 class="m-0 text-4xl nav:text-5xl">Beitrag bearbeiten</h1>
            <p class="forum-context m-0">
                <x-heroicon-o-chat-bubble-left-right aria-hidden="true" class="size-5" />
                <span>im Thema <a href="{{ $post->url() }}" class="font-semibold">{{ $thread->title }}</a></span>
            </p>
        </div>
    </header>

    <form wire:submit="save" class="forum-panel forum-compose" novalidate data-test="edit-post-form">
        {{ $this->form }}

        <div class="forum-compose-foot">
            <a href="{{ $post->url() }}" class="button-ghost">Abbrechen</a>
            <button type="submit" class="button-primary gap-2" wire:loading.attr="disabled" data-test="edit-post-submit">
                <x-heroicon-m-check aria-hidden="true" class="size-5" />
                Änderungen speichern
            </button>
        </div>
    </form>

    <x-filament-actions::modals />
</div>
