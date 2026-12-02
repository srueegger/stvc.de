@php
    use App\Routing\ContentUrl;
@endphp
<x-layouts.site :meta="$meta">
    <div class="flex flex-col gap-8">
        <header class="flex max-w-3xl flex-col gap-3">
            <h1 class="m-0 text-4xl nav:text-5xl">{{ $section->title }}</h1>
            @if (filled($section->description))
                <p class="m-0 text-lg text-muted">{!! nl2br(e($section->description)) !!}</p>
            @endif
            <p class="m-0"><a href="{{ ContentUrl::overview('archive') }}">Zurück zum Archiv</a></p>
        </header>

        @if ($pages->isEmpty())
            <x-empty-state>In diesem Bereich gibt es noch keine Seiten.</x-empty-state>
        @else
            <ul class="m-0 flex max-w-3xl list-none flex-col gap-3 p-0">
                @foreach ($pages as $archivePage)
                    <li data-test="archive-page"><a href="{{ ContentUrl::for($archivePage->setRelation('section', $section)) }}" class="text-lg">{{ $archivePage->title }}</a></li>
                @endforeach
            </ul>
            {{ $pages->links() }}
        @endif
    </div>
</x-layouts.site>
