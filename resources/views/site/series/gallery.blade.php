@php
    use App\Routing\ContentUrl;
    use App\Support\MediaUrls;
@endphp
<x-layouts.site :meta="$meta">
    <div class="flex flex-col gap-8">
        <header class="flex flex-col gap-2">
            <h1 class="m-0 text-4xl nav:text-5xl">Galerie: {{ $series->title }}</h1>
            <p class="m-0"><a href="{{ ContentUrl::for($series) }}">Zurück zur Serie</a></p>
        </header>

        @if ($images->isEmpty())
            <x-empty-state>Noch keine Bilder.</x-empty-state>
        @else
            <ul class="m-0 grid list-none gap-6 p-0 sm:grid-cols-2 nav:grid-cols-3">
                @foreach ($images as $image)
                    @php($caption = $image->getCustomProperty('caption'))
                    <li>
                        <figure class="m-0 flex flex-col gap-2">
                            <a href="{{ MediaUrls::original($image) }}" class="block aspect-video overflow-hidden rounded bg-raised [&_img]:h-full [&_img]:w-full [&_img]:object-cover">
                                <x-media.image :media="$image" :alt="$series->title" sizes="(min-width: 760px) 24rem, 100vw" />
                            </a>
                            @if (is_string($caption) && trim($caption) !== '')
                                <figcaption class="text-sm text-muted">{{ trim($caption) }}</figcaption>
                            @endif
                        </figure>
                    </li>
                @endforeach
            </ul>
            {{ $images->links() }}
        @endif
    </div>
</x-layouts.site>
