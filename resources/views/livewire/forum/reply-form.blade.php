<section id="antworten" class="forum-panel" aria-labelledby="reply-heading" data-test="reply-form">
    <h2 id="reply-heading" class="forum-panel-head">
        <x-heroicon-o-arrow-uturn-left aria-hidden="true" class="size-5" />
        Antworten
    </h2>

    <form wire:submit="reply" class="forum-compose" novalidate>
        {{ $this->form }}

        <div class="forum-compose-foot">
            <button type="submit" class="button-primary gap-2" wire:loading.attr="disabled" data-test="reply-submit">
                <x-heroicon-m-paper-airplane aria-hidden="true" class="size-5" />
                Antwort senden
            </button>
        </div>
    </form>

    <x-filament-actions::modals />
</section>
