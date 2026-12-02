@php
    use App\Routing\ContentUrl;
@endphp
<x-layouts.site :meta="$meta">
    <div class="flex flex-col gap-8">
        <header class="flex flex-col gap-2">
            <h1 class="m-0 text-4xl nav:text-5xl">Charaktere: {{ $series->title }}</h1>
            <p class="m-0"><a href="{{ ContentUrl::for($series) }}">Zurück zur Serie</a></p>
        </header>

        @if ($characters->isEmpty())
            <x-empty-state>Noch keine Charaktere.</x-empty-state>
        @else
            <ul class="m-0 grid list-none gap-6 p-0 sm:grid-cols-2 nav:grid-cols-4" data-test="characters">
                @foreach ($characters as $character)
                    <li class="flex flex-col gap-3 rounded border border-line bg-surface p-4">
                        <div class="aspect-[4/3] overflow-hidden rounded bg-raised [&_img]:h-full [&_img]:w-full [&_img]:object-cover">
                            <x-media.cover :model="$character" :label="$character->name" sizes="(min-width: 760px) 16rem, 100vw" />
                        </div>
                        <div class="flex flex-col gap-1">
                            <a href="{{ ContentUrl::canonicalCharacter($character) ?? ContentUrl::characterIn($character, $series) }}" class="font-semibold">{{ $character->name }}</a>
                            @if (filled($character->actor_name))
                                <span class="text-sm text-muted">{{ $character->actor_name }}</span>
                            @endif
                            @if (filled($character->rank))
                                <span class="text-sm text-muted">{{ $character->rank }}</span>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</x-layouts.site>
