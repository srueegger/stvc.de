<section id="antworten" class="flex flex-col gap-4" aria-labelledby="reply-heading" data-test="reply-form">
    <h2 id="reply-heading" class="m-0 text-2xl">Antworten</h2>

    <form wire:submit="reply" class="flex flex-col gap-4" novalidate>
        {{ $this->form }}

        <div>
            <button type="submit" class="button-primary" wire:loading.attr="disabled" data-test="reply-submit">Antwort senden</button>
        </div>
    </form>

    <x-filament-actions::modals />
</section>
