{{-- Eigene Freundschaftsanfragen: erhaltene (annehmen, ablehnen) und gestellte (zurücknehmen). Nur für das Mitglied selbst. --}}
<div class="flex flex-col gap-8" data-test="friend-requests">
    <header class="flex flex-col gap-2">
        <h1 class="m-0 text-4xl nav:text-5xl">Freunde</h1>
        <p class="m-0 max-w-[65ch] text-muted">
            Hier siehst du, wer dich um eine Freundschaft oder eine tiefere Stufe bittet, und worum du selbst gebeten hast.
            Jede bestätigte Freundschaft zählt für deine Charakterpunkte.
            @if ($user->profileUrl())
                <a href="{{ route('members.friends', ['nickname' => new \Illuminate\Routing\EncodedParameter(rawurlencode($user->name))], false) }}" class="font-semibold">Deine Freunde ({{ \App\View\ForumFormat::count($friendsCount) }})</a>
            @endif
        </p>
    </header>

    {{-- Bleibt als Live-Region stehen; leer nimmt sie keinen Abstand ein. --}}
    <div aria-live="polite" class="empty:-mt-8">@if ($status)<p class="m-0 rounded border border-accent bg-accent-soft p-4 font-semibold text-text" role="status" data-test="friend-status">{{ $status }}</p>@endif</div>

    @error('friendship')
        <p class="m-0 rounded border border-accent p-4 font-semibold text-accent" role="alert" data-test="friend-error">{{ $message }}</p>
    @enderror

    @php
        $sections = [
            'received' => ['title' => 'Anfragen an dich', 'icon' => 'inbox-arrow-down', 'empty' => 'Im Moment wartet keine Anfrage auf deine Antwort.', 'rows' => $received],
            'sent' => ['title' => 'Deine Anfragen', 'icon' => 'paper-airplane', 'empty' => 'Du hast keine offene Anfrage gestellt.', 'rows' => $sent],
        ];
    @endphp

    @foreach ($sections as $key => $section)
        @php
            $rows = $section['rows'];
        @endphp
        <section class="forum-panel" aria-labelledby="friends-{{ $key }}-heading" data-test="friends-{{ $key }}">
            <h2 id="friends-{{ $key }}-heading" class="forum-panel-head">
                <x-dynamic-component :component="'heroicon-o-'.$section['icon']" aria-hidden="true" class="size-6" />
                {{ $section['title'] }}
                @if ($rows->isNotEmpty())
                    <span class="forum-badge">{{ $rows->count() }}</span>
                @endif
            </h2>
            @if ($rows->isEmpty())
                <p class="m-0 p-5 text-muted">{{ $section['empty'] }}</p>
            @else
                <ul class="friends-requests">
                    @foreach ($rows as $row)
                        @php
                            $other = $row->other($user);
                            $deepening = $row->level > 0;
                            $target = \App\Community\Friends\FriendLevel::tryFrom($row->level + 1);
                        @endphp
                        <li class="friends-request" wire:key="request-{{ $key }}-{{ $row->id }}" data-test="friend-request">
                            <x-forum.avatar :user="$other" :label="$other->displayName()" :size="40" />
                            <div class="flex min-w-0 flex-col gap-0.5">
                                <span class="truncate font-semibold"><x-forum.author-name :url="$other->hasPublicProfile() ? $other->profileUrl() : null" :label="$other->displayName()" /></span>
                                <span class="text-sm text-muted">
                                    @if ($key === 'received')
                                        {{ $deepening ? 'bittet um eine tiefere Freundschaft' : 'möchte mit dir befreundet sein' }}
                                    @else
                                        {{ $deepening ? 'Vertiefung angefragt' : 'Anfrage gestellt' }}
                                    @endif
                                    @if ($row->requested_at)
                                        · <time datetime="{{ $row->requested_at->toIso8601String() }}">{{ $row->requested_at->locale('de')->isoFormat('D. MMMM YYYY') }}</time>
                                    @endif
                                </span>
                                <span class="text-sm">
                                    @if ($target !== null)<x-friends.level :level="$target->value" />@endif
                                    @if ($deepening)<span class="text-muted">(bisher {{ \App\Community\Friends\FriendLevel::tryFrom($row->level)?->label() }})</span>@endif
                                </span>
                            </div>
                            <div class="friends-buttons">
                                @if ($key === 'received')
                                    <button type="button" class="button-primary" wire:click="accept({{ $row->id }})" wire:loading.attr="disabled" data-test="friend-accept">Annehmen<span class="sr-only"> von {{ $other->displayName() }}</span></button>
                                    <button type="button" class="button-ghost" wire:click="decline({{ $row->id }})" wire:loading.attr="disabled" data-test="friend-decline">Ablehnen<span class="sr-only"> von {{ $other->displayName() }}</span></button>
                                @else
                                    <button type="button" class="button-ghost" wire:click="cancel({{ $row->id }})" wire:loading.attr="disabled" data-test="friend-cancel">Zurücknehmen<span class="sr-only"> an {{ $other->displayName() }}</span></button>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    @endforeach
</div>
