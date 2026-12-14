{{-- Umfrage stellen oder ändern. Zustand: PollEditor. Alle Texte sind Klartext. --}}
<div class="flex flex-col gap-8">
    <header class="forum-head">
        <div class="flex min-w-0 flex-col gap-1">
            <h1 class="m-0 text-4xl nav:text-5xl">{{ $editing ? 'Umfrage bearbeiten' : 'Neue Umfrage' }}</h1>
            <p class="forum-context m-0">
                <x-heroicon-o-chart-bar aria-hidden="true" class="size-5" />
                <span>in den <a href="{{ route('polls.index', [], false) }}" class="font-semibold">Community-Umfragen</a></span>
            </p>
        </div>
    </header>

    @if ($next !== null)
        <div class="forum-panel" data-test="poll-wait">
            <p class="m-0 flex items-start gap-3 p-5">
                <x-heroicon-o-clock aria-hidden="true" class="mt-0.5 size-6 shrink-0 text-accent" />
                <span>Du kannst nur eine Umfrage pro Woche stellen. <strong>Deine nächste Umfrage ab {{ app(\App\Community\Polls\CommunityPolls::class)->when($next) }}.</strong></span>
            </p>
        </div>
    @else
        <form wire:submit="save" class="forum-panel forum-compose" novalidate data-test="poll-editor-form">
            @error('poll')
                <p class="m-0 font-semibold text-accent" role="alert" data-test="poll-error">{{ $message }}</p>
            @enderror

            <div class="grid gap-1">
                <label for="poll-question" class="font-semibold text-text2">Frage</label>
                <input id="poll-question" type="text" wire:model="question" maxlength="255" required class="field"
                    aria-describedby="@error('poll_question') poll-question-error @enderror" @error('poll_question') aria-invalid="true" @enderror data-test="poll-question">
                @error('poll_question')
                    <p id="poll-question-error" class="m-0 text-sm font-semibold text-accent" role="alert">{{ $message }}</p>
                @enderror
            </div>

            <fieldset class="poll-compose-options">
                <legend class="font-semibold text-text2">Antworten <span class="font-normal text-muted">({{ $optionMin }} bis {{ $optionMax }}, jede höchstens 255 Zeichen)</span></legend>
                @error('poll_options')
                    <p class="m-0 text-sm font-semibold text-accent" role="alert" data-test="poll-options-error">{{ $message }}</p>
                @enderror
                @foreach ($options as $index => $option)
                    <div class="grid gap-1" wire:key="poll-option-{{ $index }}">
                        <div class="poll-compose-row">
                            <label for="poll-option-{{ $index }}" class="sr-only">Antwort {{ $index + 1 }}</label>
                            <input id="poll-option-{{ $index }}" type="text" wire:model="options.{{ $index }}" maxlength="255" class="field"
                                placeholder="Antwort {{ $index + 1 }}" @error('poll_options.'.$index) aria-invalid="true" aria-describedby="poll-option-error-{{ $index }}" @enderror data-test="poll-option">
                            @if (count($options) > $optionMin)
                                <button type="button" class="button-ghost" wire:click="removeOption({{ $index }})" data-test="poll-option-remove">
                                    <x-heroicon-o-trash aria-hidden="true" class="size-5" />
                                    <span class="sr-only">Antwort {{ $index + 1 }} entfernen</span>
                                </button>
                            @endif
                        </div>
                        @error('poll_options.'.$index)
                            <p id="poll-option-error-{{ $index }}" class="m-0 text-sm font-semibold text-accent" role="alert">{{ $message }}</p>
                        @enderror
                    </div>
                @endforeach
                @if (count($options) < $optionMax)
                    <div>
                        <button type="button" class="button-ghost gap-2" wire:click="addOption" data-test="poll-option-add">
                            <x-heroicon-m-plus aria-hidden="true" class="size-5" />
                            Antwort hinzufügen
                        </button>
                    </div>
                @endif
            </fieldset>

            <label class="poll-check">
                <input type="checkbox" wire:model="votersPublic" data-test="poll-voters-public">
                <span>Abstimmende öffentlich zeigen</span>
            </label>
            <p class="m-0 text-sm text-muted">Deine Umfrage bleibt aktuell, bis du eine neue stellst; danach ist sie archiviert. Du kannst sie ändern oder löschen, solange niemand abgestimmt hat. Bei deiner eigenen Umfrage kannst du nicht abstimmen.</p>

            <div class="forum-compose-foot">
                <a href="{{ $editing ? route('polls.show', $pollId, false) : route('polls.index', [], false) }}" class="button-ghost">Abbrechen</a>
                <button type="submit" class="button-primary gap-2" wire:loading.attr="disabled" data-test="poll-editor-submit">
                    <x-heroicon-m-check aria-hidden="true" class="size-5" />
                    {{ $editing ? 'Änderungen speichern' : 'Umfrage stellen' }}
                </button>
            </div>
        </form>
    @endif
</div>
