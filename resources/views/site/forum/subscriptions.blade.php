<x-layouts.community :meta="$meta">
    <div class="flex flex-col gap-8">
        <header class="forum-head">
            <div class="flex min-w-0 flex-col gap-1">
                <h1 class="m-0 text-4xl nav:text-5xl">Meine Abos</h1>
                <p class="m-0 max-w-[65ch] text-muted">Themen mit neuen Beiträgen stehen oben. E-Mails zu neuen Antworten schaltest du in den <a href="{{ route('account.settings', [], false) }}" class="font-semibold">Kontoeinstellungen</a> ein oder aus.</p>
            </div>
            <form method="POST" action="{{ route('forum.read-all', [], false) }}" class="forum-toolbar m-0">
                @csrf
                <button type="submit" class="button-ghost" data-test="forum-read-all">
                    <x-heroicon-o-check-circle aria-hidden="true" class="size-5" />
                    Alle als gelesen markieren
                </button>
            </form>
        </header>

        @if ($threads->isEmpty())
            <x-empty-state>Du hast noch keine Themen abonniert. Wenn du ein Thema eröffnest oder antwortest, abonnierst du es automatisch.</x-empty-state>
        @else
            <ul class="forum-threads" data-test="thread-list">
                @foreach ($threads as $thread)
                    @include('site.forum.partials.thread-row', ['thread' => $thread, 'unread' => (bool) $thread->is_unread])
                @endforeach
            </ul>
            {{ $threads->links() }}
        @endif
    </div>
</x-layouts.community>
