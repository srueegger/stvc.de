@props([
    'episode',
])
@php
    use App\Routing\ContentUrl;

    /** @var \App\Models\Episode $episode */
    $number = $episode->season === null
        ? ($episode->number_overall !== null ? 'Film '.$episode->number_overall : 'Film')
        : 'S'.$episode->season->number.' · E'.$episode->number_in_season;
@endphp
<li {{ $attributes->class('grid gap-1 rounded border border-line bg-surface p-4 nav:grid-cols-[7rem_minmax(0,1fr)_auto] nav:items-center nav:gap-4') }}>
    <span class="text-sm text-muted">{{ $number }}</span>
    <div class="flex min-w-0 flex-col gap-1">
        <a href="{{ ContentUrl::for($episode) }}" class="font-semibold">{{ $episode->title }}</a>
        @if (filled($episode->original_title))
            <span class="text-sm text-muted">{{ $episode->original_title }}</span>
        @endif
        @if ($episode->aired_de)
            <span class="text-sm text-muted">Erstausstrahlung DE: <time datetime="{{ $episode->aired_de->format('Y-m-d') }}">{{ $episode->aired_de->locale('de')->isoFormat('D. MMMM YYYY') }}</time></span>
        @endif
    </div>
    <x-rating :value="$episode->rating" :max="10" />
</li>
