@php
    use App\Routing\ContentUrl;
    use Illuminate\Support\Number;
@endphp
<x-layouts.site :meta="$meta">
    <div class="flex flex-col gap-10">
        <header class="flex max-w-3xl flex-col gap-3">
            <h1 class="m-0 text-4xl nav:text-5xl">Archiv</h1>
            <p class="m-0 text-lg text-muted">Technikcenter, Rückblicke und weitere Beiträge aus der Geschichte des STVC.</p>
        </header>

        @forelse ($sections as $section)
            @if ($loop->first)
                <ul class="m-0 grid list-none gap-6 p-0 sm:grid-cols-2 nav:grid-cols-3">
            @endif
                <li class="flex flex-col gap-2" data-test="archive-section">
                    <h2 class="m-0 text-xl leading-snug"><a href="{{ ContentUrl::for($section) }}">{{ $section->title }}</a></h2>
                    @if (filled($section->description))
                        <p class="m-0 text-muted">{!! nl2br(e($section->description)) !!}</p>
                    @endif
                    <p class="m-0 text-sm text-muted">{{ Number::format($section->published_pages_count, locale: 'de') }} {{ $section->published_pages_count === 1 ? 'Seite' : 'Seiten' }}</p>
                </li>
            @if ($loop->last)
                </ul>
            @endif
        @empty
            <x-empty-state>Das Archiv ist noch leer.</x-empty-state>
        @endforelse
    </div>
</x-layouts.site>
