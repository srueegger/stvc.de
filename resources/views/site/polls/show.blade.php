{{-- Eine Community-Umfrage mit Kommentaren. Nicht mehr aktuelle Umfragen (archiviert) zeigen nur das Ergebnis. --}}
<x-layouts.community :meta="$meta">
    <div class="flex flex-col gap-8">
        <header class="forum-head">
            <div class="flex min-w-0 flex-col gap-2">
                <h1 class="m-0 break-words text-4xl nav:text-5xl">Umfrage von {{ $poll->authorLabel() }}</h1>
                <p class="forum-context m-0">
                    <x-forum.avatar :user="$poll->author" :label="$poll->authorLabel()" :size="24" />
                    <span>
                        @if ($poll->authorProfileUrl() !== null)
                            <a href="{{ $poll->authorProfileUrl() }}" class="font-semibold">{{ $poll->authorLabel() }}</a>,
                        @else
                            <span class="font-semibold">{{ $poll->authorLabel() }}</span>,
                        @endif
                        <time datetime="{{ $poll->created_at->toIso8601String() }}" title="{{ \App\View\ForumFormat::full($poll->created_at) }}">{{ \App\View\ForumFormat::when($poll->created_at) }}</time>
                    </span>
                    @unless ($open)
                        <span class="forum-badge" data-test="poll-archived"><x-heroicon-o-archive-box aria-hidden="true" class="size-3.5" />Archiviert</span>
                    @endunless
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-3">
                <a href="{{ route('polls.index', [], false) }}" class="button-ghost">Alle Umfragen</a>
                @if ($canUpdate)
                    <a href="{{ route('polls.edit', $poll, false) }}" class="button-ghost gap-2" data-test="poll-edit"><x-heroicon-o-pencil-square aria-hidden="true" class="size-5" />Bearbeiten</a>
                @endif
                @if ($canDelete)
                    <form method="POST" action="{{ route('polls.destroy', $poll, false) }}" onsubmit="return confirm('Diese Umfrage wirklich löschen?')" class="m-0">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="button-ghost gap-2" data-test="poll-delete"><x-heroicon-o-trash aria-hidden="true" class="size-5" />Löschen</button>
                    </form>
                @endif
            </div>
        </header>

        @unless ($open)
            <p class="m-0 flex items-start gap-3" data-test="poll-archive-note">
                <x-heroicon-o-archive-box aria-hidden="true" class="mt-0.5 size-6 shrink-0 text-accent" />
                <span>
                    Diese Umfrage ist archiviert: Du siehst das Ergebnis, aber es lässt sich nicht mehr mitmachen.
                    @if ($current !== null && $current->id !== $poll->id)
                        <a href="{{ $current->url() }}" class="font-semibold">Zur aktuellen Umfrage</a>
                    @endif
                </span>
            </p>
        @endunless

        <livewire:community.poll-box :poll="$poll" :key="'poll-'.$poll->id" />

        <livewire:community.poll-comments :poll="$poll" :key="'poll-comments-'.$poll->id" />
    </div>
</x-layouts.community>
