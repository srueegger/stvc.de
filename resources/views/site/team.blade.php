@php
    use App\Routing\ContentUrl;
    use App\View\Excerpt;
@endphp
<x-layouts.site :meta="$meta">
    <div class="flex flex-col gap-8">
        <header class="flex flex-col gap-2">
            <h1 class="m-0 text-4xl nav:text-5xl">Team</h1>
        </header>

        @if ($authors->isEmpty())
            <x-empty-state>Noch keine Teammitglieder.</x-empty-state>
        @else
            <ul class="m-0 grid list-none gap-6 p-0 sm:grid-cols-2 nav:grid-cols-3" data-test="team">
                @foreach ($authors as $author)
                    @php($bio = Excerpt::from($author->bio, 140))
                    <li class="flex flex-col gap-3 rounded border border-line bg-surface p-4">
                        <div class="aspect-[4/3] overflow-hidden rounded bg-raised [&_img]:h-full [&_img]:w-full [&_img]:object-cover">
                            <x-media.cover :model="$author" :label="$author->name" sizes="(min-width: 760px) 16rem, 100vw" />
                        </div>
                        <a href="{{ ContentUrl::for($author) }}" class="font-semibold">{{ $author->name }}</a>
                        @if ($bio)
                            <p class="m-0 text-sm text-muted">{{ $bio }}</p>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</x-layouts.site>
