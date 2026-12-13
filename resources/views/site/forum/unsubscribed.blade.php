<x-layouts.community :meta="$meta">
    <div class="forum-panel forum-notice">
        <span class="forum-notice-icon" aria-hidden="true"><x-heroicon-o-bell-slash /></span>
        <div class="flex min-w-0 flex-col gap-3">
            <h1 class="m-0 text-3xl nav:text-4xl">Benachrichtigung abbestellt</h1>
            <p class="m-0 text-lg" data-test="unsubscribed">Du bekommst zu diesem Thema keine E-Mails mehr. Das Abo selbst bleibt bestehen: Themen mit neuen Antworten siehst du weiterhin unter „Meine Abos“.</p>
            <p class="m-0 text-muted">Alle E-Mails zu Antworten im Forum schaltest du in den <a href="{{ route('account.settings', [], false) }}" class="font-semibold">Kontoeinstellungen</a> ab.</p>
            <div class="mt-2 flex flex-wrap gap-2">
                <a href="{{ route('forum.subscriptions', [], false) }}" class="button-ghost">
                    <x-heroicon-o-bookmark aria-hidden="true" class="size-5" />
                    Meine Abos
                </a>
                <a href="{{ route('forum.index', [], false) }}" class="button-ghost">
                    <x-heroicon-o-chat-bubble-left-right aria-hidden="true" class="size-5" />
                    Zum Forum
                </a>
            </div>
        </div>
    </div>
</x-layouts.community>
