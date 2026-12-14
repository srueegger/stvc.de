{{--
    Profilseite. Erhält nur $profile aus App\Members\ProfilePresenter (bereits nach Sichtbarkeit
    gefiltert), nie das Benutzermodell.
    Erweiterungen späterer Pläne (Forum, Freunde, Bewertung, Gästebuch) schieben ihre Bereiche in
    die Stacks "member-profile.facts" (weitere Angaben im Kopf) und "member-profile.sections"
    (eigene Abschnitte unter dem Profil). Ohne Einträge erscheint nichts.
--}}
<x-layouts.community :meta="$meta">
    <article class="flex flex-col gap-8" data-test="member-profile">
        <header class="flex flex-col gap-5 sm:flex-row sm:items-center">
            @if ($profile['avatar'] !== null)
                <img src="{{ $profile['avatar'] }}" alt="" width="128" height="128" class="size-32 shrink-0 rounded-full object-cover" data-test="avatar">
            @else
                <span aria-hidden="true" class="inline-flex size-32 shrink-0 items-center justify-center rounded-full border border-line bg-accent-soft text-5xl font-bold text-accent" data-test="avatar-placeholder">{{ $profile['initial'] }}</span>
            @endif
            <div class="flex min-w-0 flex-col gap-2">
                <h1 class="m-0 break-words text-4xl nav:text-5xl">{{ $profile['name'] }}</h1>
                <p class="m-0 text-lg font-semibold text-muted" data-test="member-rank">{{ $profile['rank'] }}</p>
            </div>
        </header>

        <dl class="m-0 grid gap-x-8 gap-y-3 sm:grid-cols-2" data-test="member-facts">
            <div class="flex flex-col gap-0.5">
                <dt class="text-sm text-muted">Mitglied seit</dt>
                <dd class="m-0 font-semibold">{{ $profile['member_since'] }}</dd>
            </div>
            @if ($profile['last_seen'] !== null)
                <div class="flex flex-col gap-0.5">
                    <dt class="text-sm text-muted">Zuletzt aktiv</dt>
                    <dd class="m-0 font-semibold">{{ $profile['last_seen'] }}</dd>
                </div>
            @endif
            @if ($profile['birthday'] !== null)
                <div class="flex flex-col gap-0.5">
                    <dt class="text-sm text-muted">{{ $profile['birthday']['label'] }}</dt>
                    <dd class="m-0 font-semibold">{{ $profile['birthday']['value'] }}</dd>
                </div>
            @endif
            @if ($profile['location'] !== null)
                <div class="flex flex-col gap-0.5">
                    <dt class="text-sm text-muted">Wohnort</dt>
                    <dd class="m-0 font-semibold">{{ $profile['location'] }}</dd>
                </div>
            @endif
            @includeWhen($profile['points'] !== null, 'site.members.partials.standing')
            @stack('member-profile.facts')
        </dl>

        @if ($profile['motto'] !== null)
            <blockquote class="m-0 border-l-4 border-accent pl-4 text-xl italic" data-test="member-motto">{{ $profile['motto'] }}</blockquote>
        @endif

        @if ($profile['fields'] !== [] || $profile['homepage'] !== null)
            <section class="flex flex-col gap-4" aria-labelledby="member-about">
                <h2 id="member-about" class="m-0 text-2xl">Über {{ $profile['name'] }}</h2>
                <dl class="m-0 grid gap-x-8 gap-y-4 sm:grid-cols-2">
                    @foreach ($profile['fields'] as $field)
                        <div class="flex flex-col gap-0.5">
                            <dt class="text-sm text-muted">{{ $field['label'] }}</dt>
                            <dd class="m-0 whitespace-pre-line break-words">{{ $field['value'] }}</dd>
                        </div>
                    @endforeach
                    @if ($profile['homepage'] !== null)
                        <div class="flex flex-col gap-0.5">
                            <dt class="text-sm text-muted">Homepage</dt>
                            <dd class="m-0 break-words"><a href="{{ $profile['homepage']['url'] }}" rel="nofollow ugc noopener">{{ $profile['homepage']['label'] }}</a></dd>
                        </div>
                    @endif
                </dl>
            </section>
        @endif

        @if ($profile['awards'] !== [])
            <section class="flex flex-col gap-4" aria-labelledby="member-awards" data-test="member-awards">
                <h2 id="member-awards" class="m-0 text-2xl">Awards</h2>
                <ul class="m-0 flex list-none flex-wrap gap-3 p-0">
                    @foreach ($profile['awards'] as $award)
                        <li class="m-0"><img src="{{ $award['image'] }}" alt="{{ $award['name'] }}" title="{{ $award['name'] }}" loading="lazy" class="h-auto max-w-full rounded"></li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if ($friendsOf !== null)
            @push('member-profile.sections')
                <livewire:community.friendship-button :member="$friendsOf" />
            @endpush
        @endif

        @if ($ratingsOf !== null)
            @push('member-profile.sections')
                @include('site.members.partials.ratings')
            @endpush
        @endif

        @if ($currentPoll !== null)
            @push('member-profile.sections')
                @include('site.members.partials.poll')
            @endpush
        @endif

        @stack('member-profile.sections')
    </article>
</x-layouts.community>
