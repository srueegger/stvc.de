{{-- Abschnitt „Umfrage hinzufügen“ im Formular für neue Themen (nur in Foren mit Umfragen). Zustand: NewThread. --}}
@php
    $optionMax = \App\Community\Polls\PollRules::OPTIONS_FORUM[1];
    $optionMin = \App\Community\Polls\PollRules::OPTIONS_FORUM[0];
@endphp
<section class="poll-compose" data-test="poll-compose">
    <h2 class="m-0 text-xl">
        <button type="button" class="poll-compose-toggle" wire:click="togglePoll" aria-expanded="{{ $withPoll ? 'true' : 'false' }}" aria-controls="poll-compose-body" data-test="poll-compose-toggle">
            @if ($withPoll)
                <x-heroicon-m-chevron-down aria-hidden="true" class="size-5" />
            @else
                <x-heroicon-m-chevron-right aria-hidden="true" class="size-5" />
            @endif
            Umfrage hinzufügen <span class="font-normal text-muted">(freiwillig)</span>
        </button>
    </h2>

    @error('poll')
        <p class="m-0 font-semibold text-accent" role="alert" data-test="poll-error">{{ $message }}</p>
    @enderror

    @if ($withPoll)
        <div id="poll-compose-body" class="poll-compose-body">
            <div class="grid gap-1">
                <label for="poll-question" class="font-semibold text-text2">Frage</label>
                <input id="poll-question" type="text" wire:model="pollQuestion" maxlength="255" required class="field"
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
                @foreach ($pollOptions as $index => $option)
                    <div class="grid gap-1" wire:key="poll-option-{{ $index }}">
                        <div class="poll-compose-row">
                            <label for="poll-option-{{ $index }}" class="sr-only">Antwort {{ $index + 1 }}</label>
                            <input id="poll-option-{{ $index }}" type="text" wire:model="pollOptions.{{ $index }}" maxlength="255" class="field"
                                placeholder="Antwort {{ $index + 1 }}" @error('poll_options.'.$index) aria-invalid="true" aria-describedby="poll-option-error-{{ $index }}" @enderror data-test="poll-option">
                            @if (count($pollOptions) > $optionMin)
                                <button type="button" class="button-ghost" wire:click="removePollOption({{ $index }})" data-test="poll-option-remove">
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
                @if (count($pollOptions) < $optionMax)
                    <div>
                        <button type="button" class="button-ghost gap-2" wire:click="addPollOption" data-test="poll-option-add">
                            <x-heroicon-m-plus aria-hidden="true" class="size-5" />
                            Antwort hinzufügen
                        </button>
                    </div>
                @endif
            </fieldset>

            @if (count($pollOptions) === 2)
                <div class="grid gap-1">
                    <label for="poll-majority" class="font-semibold text-text2">Absolute Mehrheit nötig für <span class="font-normal text-muted">(freiwillig)</span></label>
                    <select id="poll-majority" wire:model="pollMajority" class="field" @error('poll_majority') aria-invalid="true" @enderror data-test="poll-majority">
                        <option value="">Keine Antwort</option>
                        @foreach ($pollOptions as $index => $option)
                            <option value="{{ $index }}">{{ filled(trim($option)) ? trim($option) : 'Antwort '.($index + 1) }}</option>
                        @endforeach
                    </select>
                    @error('poll_majority')
                        <p class="m-0 text-sm font-semibold text-accent" role="alert">{{ $message }}</p>
                    @enderror
                </div>
            @endif

            <label class="poll-check">
                <input type="checkbox" wire:model="pollVotersPublic" data-test="poll-voters-public">
                <span>Wer wie abgestimmt hat, ist für alle sichtbar</span>
            </label>
            <p class="m-0 text-sm text-muted">Die Umfrage läuft {{ \App\Community\Polls\PollRules::FORUM_DURATION_DAYS }} Tage oder bis das Thema geschlossen wird. Bei deiner eigenen Umfrage kannst du nicht abstimmen.</p>
        </div>
    @endif
</section>
