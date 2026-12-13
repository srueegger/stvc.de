<x-layouts.community :meta="$meta">
    <div class="flex flex-col gap-8">
        <header class="flex flex-col gap-2">
            <h1 class="m-0 text-4xl nav:text-5xl">Meine Abos</h1>
            <p class="m-0 text-muted">Themen mit neuen Beiträgen stehen oben. E-Mails zu neuen Antworten schaltest du in den <a href="{{ route('account.settings', [], false) }}" class="font-semibold">Kontoeinstellungen</a> ein oder aus.</p>
            <form method="POST" action="{{ route('forum.read-all', [], false) }}" class="m-0 mt-2">
                @csrf
                <button type="submit" class="button-ghost" data-test="forum-read-all">Alle als gelesen markieren</button>
            </form>
        </header>

        @if ($threads->isEmpty())
            <x-empty-state>Du hast noch keine Themen abonniert. Wenn du ein Thema eröffnest oder antwortest, abonnierst du es automatisch.</x-empty-state>
        @else
            <ul class="forum-list m-0 list-none p-0" data-test="thread-list">
                @foreach ($threads as $thread)
                    @include('site.forum.partials.thread-row', ['thread' => $thread, 'unread' => (bool) $thread->is_unread])
                @endforeach
            </ul>
            {{ $threads->links() }}
        @endif
    </div>
</x-layouts.community>
