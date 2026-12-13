<x-layouts.community :meta="$meta">
    <div class="flex flex-col gap-4">
        <h1 class="m-0 text-4xl nav:text-5xl">Benachrichtigung abbestellt</h1>
        <p class="m-0 text-lg" data-test="unsubscribed">Du bekommst zu diesem Thema keine E-Mails mehr. Das Abo selbst bleibt bestehen: Themen mit neuen Antworten siehst du weiterhin unter „Meine Abos“.</p>
        <p class="m-0 text-muted">Alle E-Mails zu Antworten im Forum schaltest du in den <a href="{{ route('account.settings', [], false) }}" class="font-semibold">Kontoeinstellungen</a> ab.</p>
    </div>
</x-layouts.community>
