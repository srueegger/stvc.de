{{-- Abschnitt „Freunde“ im Profil: Zahl, die engsten Freunde und der Knopf des Betrachters.
     Nur bestätigte Freundschaften sind öffentlich; Anfragen sieht nur, wer sie betrifft. --}}
<section class="forum-panel" aria-labelledby="member-friends-heading" data-test="member-friends">
    <h2 id="member-friends-heading" class="forum-panel-head">
        <x-heroicon-o-user-group aria-hidden="true" class="size-6" />
        Freunde
        <span class="forum-badge" data-test="friends-count">{{ \App\View\ForumFormat::count($count) }}<span class="sr-only"> {{ $count === 1 ? 'Freund' : 'Freunde' }}</span></span>
    </h2>

    <div class="friends-body">
        @if ($friends->isEmpty())
            <p class="m-0 text-muted">{{ $member->name }} hat noch keine Freunde.</p>
        @else
            <ul class="friends-preview" data-test="friends-preview">
                @foreach ($friends as $friend)
                    <li class="friends-preview-item" wire:key="friend-{{ $friend->id }}">
                        <x-forum.avatar :user="$friend" :label="$friend->name" :size="40" />
                        <span class="flex min-w-0 flex-col">
                            <span class="truncate font-semibold"><x-forum.author-name :url="$friend->hasPublicProfile() ? $friend->profileUrl() : null" :label="$friend->name" /></span>
                            <x-friends.level :level="$friend->friend_level" class="text-sm" />
                        </span>
                    </li>
                @endforeach
            </ul>
            <p class="m-0"><a href="{{ route('members.friends', ['nickname' => new \Illuminate\Routing\EncodedParameter(rawurlencode($member->name))], false) }}" class="font-semibold">Alle Freunde ({{ \App\View\ForumFormat::count($count) }})</a></p>
        @endif

        @if ($canAct)
            <div class="friends-actions" data-test="friendship-actions">
                @error('friendship')
                    <p class="m-0 font-semibold text-accent" role="alert" data-test="friendship-error">{{ $message }}</p>
                @enderror

                @if ($friendship === null || ($friendship->level === 0 && $friendship->pending_by_id === null))
                    <button type="button" class="button-primary" wire:click="request" wire:loading.attr="disabled" data-test="friendship-request"><x-heroicon-o-user-plus aria-hidden="true" class="size-5" />Freundschaft anfragen</button>
                @elseif ($asked)
                    <p class="m-0 font-semibold text-text2" role="status" data-test="friendship-status">
                        {{ $friendship->level === 0 ? 'Anfrage gestellt' : 'Vertiefung angefragt' }}.
                        @if ($friendship->level > 0)
                            <x-friends.level :level="$friendship->level" />
                        @endif
                    </p>
                    <button type="button" class="button-ghost" wire:click="cancel" wire:loading.attr="disabled" data-test="friendship-cancel">Anfrage zurücknehmen</button>
                @elseif ($received)
                    <p class="m-0 font-semibold text-text2" role="status" data-test="friendship-status">
                        @if ($friendship->level === 0)
                            {{ $member->name }} möchte mit dir befreundet sein.
                        @else
                            {{ $member->name }} möchte die Freundschaft vertiefen{{ ($next = \App\Community\Friends\FriendLevel::tryFrom($friendship->level + 1)) ? ': '.$next->label() : '' }}.
                        @endif
                    </p>
                    <div class="friends-buttons">
                        <button type="button" class="button-primary" wire:click="accept" wire:loading.attr="disabled" data-test="friendship-accept">Annehmen</button>
                        <button type="button" class="button-ghost" wire:click="decline" wire:loading.attr="disabled" data-test="friendship-decline">Ablehnen</button>
                    </div>
                @else
                    <p class="m-0 flex flex-wrap items-center gap-x-3 gap-y-1 font-semibold text-text2" data-test="friendship-status">
                        <span>Ihr seid befreundet:</span>
                        <x-friends.level :level="$friendship->level" />
                        <span class="text-sm text-muted">Stufe {{ $friendship->level }} von 5</span>
                    </p>
                    @if ($confirmingEnd)
                        <div class="friends-confirm" role="alertdialog" aria-labelledby="friends-end-title" data-test="friendship-end-confirm">
                            <p id="friends-end-title" class="m-0 font-semibold">Freundschaft mit {{ $member->name }} wirklich beenden? Das lässt sich nicht rückgängig machen.</p>
                            <div class="friends-buttons">
                                <button type="button" class="button-primary" wire:click="confirmEnd" wire:loading.attr="disabled" data-test="friendship-end-yes" autofocus>Wirklich beenden</button>
                                <button type="button" class="button-ghost" wire:click="abortEnd" data-test="friendship-end-no">Abbrechen</button>
                            </div>
                        </div>
                    @else
                        <div class="friends-buttons">
                            @if ($friendship->level < \App\Community\Friends\FriendLevel::MAX)
                                <button type="button" class="button-primary" wire:click="request" wire:loading.attr="disabled" data-test="friendship-deepen">Freundschaft vertiefen</button>
                            @endif
                            <button type="button" class="button-ghost" wire:click="askEnd" data-test="friendship-end">Freundschaft beenden</button>
                        </div>
                    @endif
                @endif
            </div>
        @endif
    </div>
</section>
