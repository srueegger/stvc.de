{{-- Eigene Punkteübersicht: Stand, Aktivitätsquote, heutiges Limit, Happy Hour und die letzten Buchungen. --}}
@php
    use App\Members\ProfilePresenter;
    use App\Models\ForumPost;
    use App\View\ForumFormat;

    $fmt = fn (int $value): string => number_format($value, 0, ',', "'");
    $days = ['Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag', 'Sonntag'];
    $hours = $happyHour['hours'];
    $from = min($hours);
    $until = max($hours) + 1;
    $dayNames = collect($happyHour['days'])->map(fn (int $day): string => $days[$day - 1])->values();
    $dayText = $dayNames->count() > 1 ? $dayNames->first().' bis '.$dayNames->last() : (string) $dayNames->first();
    $partLabels = ['week' => 'Woche', 'month' => 'Monat', 'year' => 'Jahr', 'total' => 'Gesamt'];
    $weights = ['week' => 50, 'month' => 25, 'year' => 15, 'total' => 10];
@endphp
<x-layouts.community :meta="$meta">
    <div class="flex flex-col gap-8" data-test="account-points">
        <header class="flex flex-col gap-2">
            <h1 class="m-0 text-4xl nav:text-5xl">Meine Punkte</h1>
            <p class="m-0 max-w-[65ch] text-muted">Dein Stand, deine Aktivitätsquote und alle Buchungen. Alle Mitglieder findest du in der <a href="{{ route('members.leaderboard', [], false) }}" class="font-semibold">Rangliste</a>.</p>
        </header>

        <section class="forum-panel" aria-labelledby="points-standing" data-test="points-standing">
            <h2 id="points-standing" class="forum-panel-head">
                <x-heroicon-o-star aria-hidden="true" class="size-6" />
                Dein Stand
            </h2>
            <div class="flex flex-col gap-5 p-5">
                <dl class="points-figures">
                    <div><dt>Punkte</dt><dd data-test="points-total">{{ $fmt((int) $user->points) }}</dd></div>
                    <div><dt>Charakterpunkte</dt><dd data-test="points-character">{{ $fmt((int) $user->character_points) }}</dd></div>
                    <div><dt>Rang</dt><dd data-test="points-rank">{{ ProfilePresenter::rank($user) }}</dd></div>
                </dl>
                <p class="m-0" data-test="points-next-rank">
                    @if ($next !== null)
                        Dir fehlen noch <strong>{{ $fmt($next['missing']) }}</strong> Charakterpunkte bis zum Rang <strong>{{ $next['name'] }}</strong>.
                    @else
                        Du hast den höchsten Rang erreicht.
                    @endif
                </p>
            </div>
        </section>

        <section class="forum-panel" aria-labelledby="points-activity" data-test="points-activity">
            <h2 id="points-activity" class="forum-panel-head">
                <x-heroicon-o-chart-bar aria-hidden="true" class="size-6" />
                Aktivitätsquote
            </h2>
            <div class="flex flex-col gap-5 p-5">
                <p class="m-0 text-3xl font-bold" data-test="points-rate">{{ number_format($rate, 1, ',', '') }} %</p>
                <dl class="points-figures">
                    @foreach ($partLabels as $key => $label)
                        <div>
                            <dt>{{ $label }} <span class="font-normal">({{ $weights[$key] }} %)</span></dt>
                            <dd>{{ number_format($parts[$key], 1, ',', '') }} %</dd>
                        </div>
                    @endforeach
                </dl>
                <p class="m-0 text-muted">Heute gesammelt: <strong class="text-text" data-test="points-today">{{ $fmt($today) }} von {{ $fmt($limit) }}</strong> Aktionspunkten. Danach zählen Forenbeiträge und Kommentare erst morgen wieder.</p>
                <p class="m-0 text-muted" data-test="points-happy-hour">
                    <span class="forum-badge forum-badge-new">Happy Hour</span>
                    {{ $dayText }}, {{ sprintf('%02d', $from) }}:00 bis {{ sprintf('%02d', $until) }}:00 Uhr: Aktionspunkte zählen doppelt.
                </p>
            </div>
        </section>

        <section class="forum-panel" aria-labelledby="points-bookings" data-test="points-bookings">
            <h2 id="points-bookings" class="forum-panel-head">
                <x-heroicon-o-queue-list aria-hidden="true" class="size-6" />
                Letzte Buchungen
            </h2>
            @if ($bookings->isEmpty())
                <p class="m-0 p-5 text-muted">Noch keine Buchungen.</p>
            @else
                <ul class="points-board">
                    @foreach ($bookings as $booking)
                        @php
                            $post = $booking->subject instanceof ForumPost ? $booking->subject : null;
                        @endphp
                        <li class="points-booking" data-test="booking-row">
                            <span class="flex min-w-0 flex-col">
                                <span class="flex flex-wrap items-center gap-x-2 gap-y-1 font-semibold">
                                    @if ($post !== null)
                                        <a href="{{ $post->url() }}">{{ $booking->reason->label() }}</a>
                                    @else
                                        {{ $booking->reason->label() }}
                                    @endif
                                    @if ($booking->happy_hour)
                                        <span class="forum-badge forum-badge-new">Happy Hour</span>
                                    @endif
                                </span>
                                <time datetime="{{ $booking->created_at->toIso8601String() }}" class="text-sm text-muted">{{ ForumFormat::full($booking->created_at) }}</time>
                            </span>
                            <span @class(['points-value', 'points-value-negative' => $booking->amount < 0])>{{ $booking->amount > 0 ? '+' : '' }}{{ $fmt($booking->amount) }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
        {{ $bookings->links() }}
    </div>
</x-layouts.community>
