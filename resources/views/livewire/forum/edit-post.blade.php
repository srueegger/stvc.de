<div class="flex flex-col gap-8">
    @include('site.forum.partials.editor-assets')

    <header class="flex flex-col gap-2">
        <h1 class="m-0 text-4xl nav:text-5xl">Beitrag bearbeiten</h1>
        <p class="m-0 text-muted">im Thema <a href="{{ $post->url() }}" class="font-semibold">{{ $thread->title }}</a></p>
    </header>

    <form wire:submit="save" class="flex flex-col gap-6" novalidate data-test="edit-post-form">
        {{ $this->form }}

        <div class="flex flex-wrap items-center gap-4">
            <button type="submit" class="button-primary" wire:loading.attr="disabled" data-test="edit-post-submit">Änderungen speichern</button>
            <a href="{{ $post->url() }}" class="font-semibold">Abbrechen</a>
        </div>
    </form>

    <x-filament-actions::modals />
</div>
