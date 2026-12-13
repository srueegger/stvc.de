@php
    use App\Members\ProfilePresenter;
    use App\View\ForumFormat;

    $valueLabel = $period === 'gesamt' ? 'Charakterpunkte' : 'Punkte';
@endphp
<x-layouts.community :meta="$meta">
    <div class="flex flex-col gap-8">
        <header class="flex flex-col gap-2">
            <h1 class="m-0 text-4xl nav:text-5xl">Rangliste</h1>
            <p class="m-0 max-w-[65ch] text-muted">Wer ist am aktivsten? Die Gesamtwertung zählt Charakterpunkte, die Wertungen der Woche, des Monats und des Jahres die gesammelten Punkte. Administratoren stehen nicht in der Liste.</p>
        </header>

        <nav aria-label="Zeitraum" data-test="leaderboard-periods">
            <ul class="points-tabs">
                @foreach ($periods as $value => $label)
                    <li>
                        <a href="{{ route('members.leaderboard', $value === 'gesamt' ? [] : ['zeitraum' => $value], false) }}"@if ($period === $value) aria-current="page"@endif class="points-tab">{{ $label }}</a>
                    </li>
                @endforeach
            </ul>
        </nav>

        @if ($members->isEmpty())
            <x-empty-state>In diesem Zeitraum hat noch niemand Punkte gesammelt.</x-empty-state>
        @else
            <section class="forum-panel" aria-labelledby="leaderboard-heading">
                <h2 id="leaderboard-heading" class="forum-panel-head">
                    <x-heroicon-o-trophy aria-hidden="true" class="size-6" />
                    {{ $periods[$period] }}
                </h2>
                <ol class="points-board" data-test="leaderboard">
                    @foreach ($members as $member)
                        @php
                            $place = $members->firstItem() + $loop->index;
                            $url = $member->hasPublicProfile() ? $member->profileUrl() : null;
                        @endphp
                        <li class="points-row" data-test="leaderboard-row" data-place="{{ $place }}">
                            <span @class(['points-place', 'points-place-top' => $place <= 3])>
                                <span class="sr-only">Platz </span>{{ $place }}
                            </span>
                            <x-forum.avatar :user="$member" :label="$member->name" :size="40" />
                            <span class="flex min-w-0 flex-col">
                                <span class="truncate font-semibold">
                                    <x-forum.author-name :url="$url" :label="$member->name" />
                                </span>
                                <span class="truncate text-sm text-muted">{{ ProfilePresenter::rank($member) }}</span>
                            </span>
                            <span class="points-value">
                                {{ ForumFormat::count((int) $member->score) }}
                                <span class="sr-only">{{ $valueLabel }}</span>
                            </span>
                        </li>
                    @endforeach
                </ol>
            </section>
            {{ $members->links() }}
        @endif
    </div>
</x-layouts.community>
