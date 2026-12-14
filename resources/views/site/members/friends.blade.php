{{-- Alle bestätigten Freunde eines Mitglieds, die engsten zuerst. Offene Anfragen erscheinen hier nie. --}}
<x-layouts.community :meta="$meta">
    <div class="flex flex-col gap-8">
        <header class="flex flex-col gap-2">
            <h1 class="m-0 break-words text-4xl nav:text-5xl">Freunde von {{ $owner->name }}</h1>
            <p class="m-0"><a href="{{ $owner->profileUrl() }}" class="font-semibold">Zurück zum Profil</a></p>
        </header>

        @if ($friends->isEmpty())
            <x-empty-state>{{ $owner->name }} hat noch keine Freunde.</x-empty-state>
        @else
            <section class="forum-panel" aria-labelledby="friends-list-heading">
                <h2 id="friends-list-heading" class="forum-panel-head">
                    <x-heroicon-o-user-group aria-hidden="true" class="size-6" />
                    {{ \App\View\ForumFormat::count($friends->total()) }} {{ $friends->total() === 1 ? 'Freund' : 'Freunde' }}
                </h2>
                <ul class="friends-list" data-test="friends-list">
                    @foreach ($friends as $friend)
                        <li class="friends-row" data-test="friends-row">
                            <x-forum.avatar :user="$friend" :label="$friend->name" :size="40" />
                            <span class="truncate font-semibold"><x-forum.author-name :url="$friend->hasPublicProfile() ? $friend->profileUrl() : null" :label="$friend->name" /></span>
                            <x-friends.level :level="$friend->friend_level" />
                        </li>
                    @endforeach
                </ul>
            </section>
            {{ $friends->links() }}
        @endif
    </div>
</x-layouts.community>
