@php
    use App\Routing\ContentUrl;
    use App\View\SeriesRuntime;
@endphp
<x-layouts.site :meta="$meta">
    <div class="flex flex-col gap-10">
        <header class="flex max-w-3xl flex-col gap-3">
            <h1 class="m-0 text-4xl nav:text-5xl">Serien</h1>
            <p class="m-0 text-lg text-muted">Alle Serien und Filmreihen, nach Universum geordnet.</p>
        </header>

        @forelse ($universes as $universe)
            <section class="flex flex-col gap-5" aria-labelledby="universe-{{ $universe->id }}">
                <x-section-heading id="universe-{{ $universe->id }}" :level="2">{{ $universe->name }}</x-section-heading>
                <ul class="m-0 grid list-none gap-6 p-0 sm:grid-cols-2 nav:grid-cols-3">
                    @foreach ($universe->series as $series)
                        @php($runtime = SeriesRuntime::label($series))
                        <li class="flex flex-col gap-2" data-test="series-card">
                            <div class="aspect-video overflow-hidden rounded bg-raised [&_img]:h-full [&_img]:w-full [&_img]:object-cover">
                                <x-media.cover :model="$series" :label="$series->title" sizes="(min-width: 760px) 24rem, 100vw" />
                            </div>
                            <h3 class="m-0 text-xl leading-snug"><a href="{{ ContentUrl::for($series) }}">{{ $series->title }}</a></h3>
                            <p class="m-0 text-sm text-muted">
                                {{ $series->type->label() }}
                                @if (filled($series->short_title)) · {{ $series->short_title }} @endif
                                @if ($runtime) · {{ $runtime }} @endif
                            </p>
                            <p class="m-0 text-sm text-muted">{{ $series->published_episodes_count }} {{ $series->published_episodes_count === 1 ? 'Episode' : 'Episoden' }}</p>
                        </li>
                    @endforeach
                </ul>
            </section>
        @empty
            <x-empty-state>Noch keine Serien vorhanden.</x-empty-state>
        @endforelse
    </div>
</x-layouts.site>
