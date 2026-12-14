{{-- Abschnitt „Bewertung“ im Profil: gerundeter Durchschnitt mit Stufenname, Meinungen und Formular.
     Meinungen sind Klartext: escaped ausgegeben, Zeilenumbrüche über whitespace-pre-line. --}}
<section class="forum-panel" aria-labelledby="member-ratings-heading" data-test="member-ratings">
    <h2 id="member-ratings-heading" class="forum-panel-head">
        <x-heroicon-o-star aria-hidden="true" class="size-6" />
        Bewertung
    </h2>

    <div class="rating-body">
        @if ($rounded === null)
            <p class="m-0 text-muted" data-test="rating-empty">Noch keine Meinungen</p>
        @else
            <p class="rating-summary" data-test="rating-summary">
                <span class="rating-score rating-score-large" data-test="rating-average">{{ $rounded }}<span class="sr-only"> von {{ \App\Community\Ratings\RatingScale::MAX }}</span></span>
                <span class="rating-summary-text">
                    <strong data-test="rating-label">{{ \App\Community\Ratings\RatingScale::label($rounded) }}</strong>
                    <span class="text-muted" data-test="rating-count">{{ \App\View\ForumFormat::count($count) }} {{ $count === 1 ? 'Meinung' : 'Meinungen' }}</span>
                </span>
            </p>
        @endif

        @if ($canRate)
            <form wire:submit="save" class="rating-form" novalidate data-test="rating-form">
                <h3 class="m-0 text-xl">{{ $hasRated ? 'Deine Bewertung ändern' : 'Bewerte '.$member->name }}</h3>

                @error('rating')
                    <p class="m-0 font-semibold text-accent" role="alert" data-test="rating-error">{{ $message }}</p>
                @enderror

                <div class="grid gap-1">
                    <label for="rating-score" class="font-semibold text-text2">Bewertung</label>
                    <select id="rating-score" wire:model="score" class="field" required
                        @error('score') aria-invalid="true" aria-describedby="rating-score-error" @enderror data-test="rating-score">
                        <option value="">Bitte wählen</option>
                        @foreach ($scale as $value => $label)
                            <option value="{{ $value }}">{{ $value }} – {{ $label }}</option>
                        @endforeach
                    </select>
                    @error('score')
                        <p id="rating-score-error" class="m-0 text-sm font-semibold text-accent" role="alert">{{ $message }}</p>
                    @enderror
                </div>

                <div class="grid gap-1">
                    <label for="rating-opinion" class="font-semibold text-text2">Deine Meinung</label>
                    <textarea id="rating-opinion" wire:model="opinion" rows="4" maxlength="{{ \App\Community\Ratings\RatingScale::OPINION_MAX }}" class="field py-2" required
                        aria-describedby="rating-opinion-hint @error('opinion') rating-opinion-error @enderror" @error('opinion') aria-invalid="true" @enderror data-test="rating-opinion"></textarea>
                    <p id="rating-opinion-hint" class="m-0 text-sm text-muted">Pflicht, höchstens {{ \App\View\ForumFormat::count(\App\Community\Ratings\RatingScale::OPINION_MAX) }} Zeichen. Alle sehen deine Meinung, du kannst sie später ändern.</p>
                    @error('opinion')
                        <p id="rating-opinion-error" class="m-0 text-sm font-semibold text-accent" role="alert">{{ $message }}</p>
                    @enderror
                </div>

                <div class="friends-buttons items-center">
                    <button type="submit" class="button-primary" wire:loading.attr="disabled" data-test="rating-submit">Bewertung speichern</button>
                    @if ($saved)
                        <p class="m-0 font-semibold text-text2" role="status" data-test="rating-saved">Deine Bewertung ist gespeichert.</p>
                    @endif
                </div>
            </form>
        @elseif ($viewer === null)
            <p class="m-0 text-muted" data-test="rating-guest"><a href="{{ route('login', [], false) }}" class="font-semibold">Melde dich an</a>, um {{ $member->name }} zu bewerten.</p>
        @endif

        @if ($ratings->isNotEmpty())
            <ul class="rating-list" data-test="rating-list">
                @foreach ($ratings as $rating)
                    <li class="rating-item" wire:key="rating-{{ $rating->id }}" data-test="rating-item">
                        <x-forum.avatar :user="$rating->rater" :label="$rating->rater?->name ?? $rating->rater_name ?? ''" :size="40" />
                        <div class="rating-item-main">
                            <p class="rating-item-head">
                                <span class="font-semibold"><x-forum.author-name :url="$rating->rater?->hasPublicProfile() ? $rating->rater->profileUrl() : null" :label="$rating->rater?->name ?? $rating->rater_name ?? 'Unbekannt'" /></span>
                                <span class="rating-score" title="{{ \App\Community\Ratings\RatingScale::label($rating->score) }}">{{ $rating->score }}<span class="sr-only"> von {{ \App\Community\Ratings\RatingScale::MAX }}, {{ \App\Community\Ratings\RatingScale::label($rating->score) }}</span></span>
                                <span class="text-sm text-muted"><time datetime="{{ $rating->updated_at->toIso8601String() }}" title="{{ \App\View\ForumFormat::full($rating->updated_at) }}">{{ \App\View\ForumFormat::when($rating->updated_at) }}</time></span>
                            </p>
                            <p class="rating-opinion">{{ $rating->opinion }}</p>
                            @if ($isAdmin)
                                @if ($deleting === $rating->id)
                                    <div class="friends-confirm" role="alertdialog" aria-labelledby="rating-delete-title-{{ $rating->id }}" data-test="rating-delete-confirm">
                                        <p id="rating-delete-title-{{ $rating->id }}" class="m-0 font-semibold">Diese Meinung wirklich löschen? Die Bewertung zählt dann nicht mehr, das lässt sich nicht rückgängig machen.</p>
                                        <div class="friends-buttons">
                                            <button type="button" class="button-primary" wire:click="delete" wire:loading.attr="disabled" data-test="rating-delete-yes" autofocus>Wirklich löschen</button>
                                            <button type="button" class="button-ghost" wire:click="abortDelete" data-test="rating-delete-no">Abbrechen</button>
                                        </div>
                                    </div>
                                @else
                                    <div class="friends-buttons">
                                        <button type="button" class="button-ghost" wire:click="confirmDelete({{ $rating->id }})" data-test="rating-delete"><x-heroicon-o-trash aria-hidden="true" class="size-5" />Löschen</button>
                                    </div>
                                @endif
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>

            {{ $ratings->links() }}
        @endif
    </div>
</section>
