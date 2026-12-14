{{-- Umfrage: $poll, $options (Stimmen je Antwort), $open, $ownOptionId, $canVote, $viewer, $isAuthor,
     $showResults, $voterList. Alle Texte der Umfrage werden escaped ausgegeben. --}}
@php
    $total = max(0, (int) $poll->votes_count);
    $percent = fn (int $votes): int => $total === 0 ? 0 : (int) round($votes / $total * 100);
    $voteWord = fn (int $votes): string => \App\View\ForumFormat::count($votes).($votes === 1 ? ' Stimme' : ' Stimmen');
@endphp
<section class="forum-panel poll-box" aria-labelledby="poll-title-{{ $poll->id }}" data-test="poll-box">
    <h2 id="poll-title-{{ $poll->id }}" class="forum-panel-head">
        <x-heroicon-o-chart-bar aria-hidden="true" class="size-6" />
        <span class="min-w-0 [overflow-wrap:anywhere]" data-test="poll-title">{{ $poll->title }}</span>
    </h2>

    <div class="poll-body">
        <p class="poll-status" data-test="poll-status">
            @if ($open)
                @if ($poll->closes_at !== null)
                    <x-heroicon-o-clock aria-hidden="true" class="size-5" />
                    <span>Endet am {{ \App\View\ForumFormat::full($poll->closes_at) }} Uhr</span>
                @else
                    <x-heroicon-o-clock aria-hidden="true" class="size-5" />
                    <span>Läuft</span>
                @endif
            @else
                <x-heroicon-o-lock-closed aria-hidden="true" class="size-5" />
                <span>{{ $poll->closes_at !== null && $poll->closes_at->isPast() ? 'Beendet am '.\App\View\ForumFormat::full($poll->closes_at).' Uhr' : 'Beendet' }}</span>
            @endif
            <span aria-hidden="true">·</span>
            <span data-test="poll-total">{{ $voteWord($total) }}</span>
        </p>

        @if ($canVote && ! $showResults)
            <form wire:submit="vote" class="poll-form" novalidate data-test="poll-form">
                <fieldset class="poll-options">
                    <legend class="sr-only">Antworten zu „{{ $poll->title }}“</legend>
                    @foreach ($options as $option)
                        <label class="poll-option" wire:key="poll-choice-{{ $option->id }}">
                            <input type="radio" name="choice-{{ $poll->id }}" value="{{ $option->id }}" wire:model="choice" data-test="poll-choice">
                            <span class="poll-option-label">{{ $option->label }}</span>
                            @if ($option->needs_majority)
                                <span class="forum-badge" data-test="poll-majority">Absolute Mehrheit nötig</span>
                            @endif
                        </label>
                    @endforeach
                </fieldset>
                @error('choice')
                    <p class="m-0 font-semibold text-accent" role="alert" data-test="poll-choice-error">{{ $message }}</p>
                @enderror
                @error('poll')
                    <p class="m-0 font-semibold text-accent" role="alert" data-test="poll-error">{{ $message }}</p>
                @enderror
                @error('option')
                    <p class="m-0 font-semibold text-accent" role="alert" data-test="poll-error">{{ $message }}</p>
                @enderror
                <div class="poll-actions">
                    <button type="submit" class="button-primary" wire:loading.attr="disabled" data-test="poll-submit">Abstimmen</button>
                    <button type="button" class="button-ghost" wire:click="showResults" data-test="poll-show-results">Ergebnis anzeigen</button>
                </div>
            </form>
        @elseif ($showResults)
            @error('poll')
                <p class="m-0 font-semibold text-accent" role="alert" data-test="poll-error">{{ $message }}</p>
            @enderror
            <ol class="poll-results" data-test="poll-results">
                @foreach ($options as $option)
                    @php($share = $percent($option->votes_count))
                    <li class="poll-result" wire:key="poll-result-{{ $option->id }}" data-test="poll-result">
                        <p class="poll-result-head">
                            <span class="poll-option-label">{{ $option->label }}</span>
                            @if ($ownOptionId === $option->id)
                                <span class="forum-badge forum-badge-author" data-test="poll-own"><x-heroicon-s-check-circle aria-hidden="true" class="size-3.5" />Deine Wahl</span>
                            @endif
                            @if ($option->needs_majority)
                                <span class="forum-badge" data-test="poll-majority">Absolute Mehrheit nötig</span>
                            @endif
                        </p>
                        <div class="poll-bar-row">
                            <div class="poll-bar" aria-hidden="true"><span class="poll-bar-fill" style="width: {{ $share }}%"></span></div>
                            <p class="poll-figures"><strong data-test="poll-percent">{{ $share }} %</strong> <span class="text-muted" data-test="poll-votes">{{ $voteWord($option->votes_count) }}</span></p>
                        </div>
                    </li>
                @endforeach
            </ol>
        @else
            <ul class="poll-plain" data-test="poll-plain">
                @foreach ($options as $option)
                    <li>
                        <span class="poll-option-label">{{ $option->label }}</span>
                        @if ($option->needs_majority)
                            <span class="forum-badge">Absolute Mehrheit nötig</span>
                        @endif
                    </li>
                @endforeach
            </ul>
            @if ($open)
                <p class="m-0 text-muted" data-test="poll-note">
                    @if ($viewer === null)
                        <a href="{{ route('login', [], false) }}" class="font-semibold">Melde dich an</a>, um abzustimmen.
                    @elseif ($isAuthor)
                        Bei deiner eigenen Umfrage kannst du nicht abstimmen.
                    @else
                        Bestätige deine E-Mail-Adresse, um abzustimmen.
                    @endif
                </p>
            @endif
            <div class="poll-actions">
                <button type="button" class="button-ghost" wire:click="showResults" data-test="poll-show-results">Ergebnis anzeigen</button>
            </div>
        @endif

        @if ($poll->voters_public)
            <div class="poll-voters">
                <button type="button" class="poll-compose-toggle" wire:click="toggleVoters" aria-expanded="{{ $voterList !== null ? 'true' : 'false' }}" aria-controls="poll-voters-{{ $poll->id }}" data-test="poll-voters-toggle">
                    @if ($voterList !== null)
                        <x-heroicon-m-chevron-down aria-hidden="true" class="size-5" />
                    @else
                        <x-heroicon-m-chevron-right aria-hidden="true" class="size-5" />
                    @endif
                    Wer hat abgestimmt?
                </button>
                <div id="poll-voters-{{ $poll->id }}">
                    @if ($voterList !== null)
                        @if ($voterList->isEmpty())
                            <p class="m-0 text-muted" data-test="poll-voters">Noch niemand.</p>
                        @else
                            <ul class="poll-voter-list" data-test="poll-voters">
                                @foreach ($voterList as $voter)
                                    <li data-test="poll-voter">
                                        <x-forum.author-name :url="$voter->user?->hasPublicProfile() ? $voter->user->profileUrl() : null" :label="$voter->user?->displayName() ?? $voter->voter_name ?? \App\Models\User::ANONYMIZED_NAME" />
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    @endif
                </div>
            </div>
        @endif
    </div>
</section>
