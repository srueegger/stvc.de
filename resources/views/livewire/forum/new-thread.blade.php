<div class="flex flex-col gap-8">
    @include('site.forum.partials.editor-assets')

    <header class="flex flex-col gap-2">
        <h1 class="m-0 text-4xl nav:text-5xl">Neues Thema</h1>
        <p class="m-0 text-muted">im Forum <a href="{{ route('forum.show', $forum, false) }}" class="font-semibold">{{ $forum->name }}</a></p>
    </header>

    <form wire:submit="create" class="flex flex-col gap-6" novalidate data-test="new-thread-form">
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

        <div>
            <button type="submit" class="button-primary" wire:loading.attr="disabled" data-test="new-thread-submit">Thema eröffnen</button>
        </div>
    </form>

    <x-filament-actions::modals />

    {{-- Livewire schreibt beim Start den Serverstand (leer) in die Felder. Wer schneller tippt als die Skripte laden,
         verlöre den Titel: die getippten Werte vor dem Start merken und danach wieder eintragen. --}}
    <script>
        document.addEventListener('livewire:init', () => {
            const typed = [...document.querySelectorAll('[data-test="new-thread-form"] input[wire\\:model]')]
                .filter((input) => input.value !== '')
                .map((input) => [input, input.value]);

            document.addEventListener('livewire:initialized', () => typed.forEach(([input, value]) => {
                input.value = value;
                input.dispatchEvent(new Event('input', { bubbles: true }));
            }), { once: true });
        }, { once: true });
    </script>
</div>
