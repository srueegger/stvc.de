<div class="flex flex-col gap-8">
    @include('site.forum.partials.editor-assets')

    <header class="forum-head">
        <div class="flex min-w-0 flex-col gap-1">
            <h1 class="m-0 text-4xl nav:text-5xl">Neues Thema</h1>
            <p class="forum-context m-0">
                <x-heroicon-o-folder aria-hidden="true" class="size-5" />
                <span>im Forum <a href="{{ route('forum.show', $forum, false) }}" class="font-semibold">{{ $forum->name }}</a></span>
            </p>
        </div>
    </header>

    <form wire:submit="create" class="forum-panel forum-compose" novalidate data-test="new-thread-form">
        <div class="grid gap-1">
            <label for="thread-title" class="font-semibold text-text2">Titel</label>
            <input id="thread-title" type="text" wire:model="title" maxlength="120" required class="field"
                aria-describedby="thread-title-hint @error('title') thread-title-error @enderror" @error('title') aria-invalid="true" @enderror>
            <p id="thread-title-hint" class="m-0 text-sm text-muted">3 bis 120 Zeichen.</p>
            @error('title')
                <p id="thread-title-error" class="m-0 text-sm font-semibold text-accent" role="alert">{{ $message }}</p>
            @enderror
        </div>

        <div class="grid gap-1">
            <label for="thread-description" class="font-semibold text-text2">Beschreibung <span class="font-normal text-muted">(freiwillig)</span></label>
            <input id="thread-description" type="text" wire:model="description" maxlength="255" class="field"
                aria-describedby="thread-description-hint @error('description') thread-description-error @enderror" @error('description') aria-invalid="true" @enderror>
            <p id="thread-description-hint" class="m-0 text-sm text-muted">Ein kurzer Satz unter dem Titel, höchstens 255 Zeichen.</p>
            @error('description')
                <p id="thread-description-error" class="m-0 text-sm font-semibold text-accent" role="alert">{{ $message }}</p>
            @enderror
        </div>

        {{ $this->form }}

        @if ($forum->polls_allowed)
            @include('livewire.forum.partials.new-thread-poll')
        @endif

        <div class="forum-compose-foot">
            <a href="{{ route('forum.show', $forum, false) }}" class="button-ghost">Abbrechen</a>
            <button type="submit" class="button-primary gap-2" wire:loading.attr="disabled" data-test="new-thread-submit">
                <x-heroicon-m-paper-airplane aria-hidden="true" class="size-5" />
                Thema eröffnen
            </button>
        </div>
    </form>

    <x-filament-actions::modals />
</div>
