@php
    use App\Http\Controllers\Site\MemberIndexController;
    use App\Members\ProfilePresenter;
@endphp
<x-layouts.community :meta="$meta">
    <div class="flex flex-col gap-8">
        <header class="flex flex-col gap-2">
            <h1 class="m-0 text-4xl nav:text-5xl">Mitglieder</h1>
        </header>

        <form method="get" action="{{ route('members.index', [], false) }}" role="search" aria-label="Mitglieder suchen" class="flex flex-wrap items-end gap-4" data-test="member-filter">
            <div class="flex min-w-48 flex-1 flex-col gap-1">
                <label for="member-search" class="text-sm font-semibold">Nickname beginnt mit</label>
                <input id="member-search" type="search" name="suche" value="{{ $search }}" class="field" autocomplete="off" maxlength="{{ MemberIndexController::SEARCH_MAX_LENGTH }}">
            </div>
            <div class="flex min-w-40 flex-col gap-1">
                <label for="member-sort" class="text-sm font-semibold">Sortierung</label>
                <select id="member-sort" name="sortierung" class="field">
                    @foreach (MemberIndexController::SORTS as $value => $label)
                        <option value="{{ $value }}" @selected($sort === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <label class="flex min-h-11 items-center gap-2">
                <input type="checkbox" name="aktiv" value="1" @checked($activeOnly) class="size-5 accent-[var(--accent)]">
                <span>Nur aktive Konten</span>
            </label>
            <button type="submit" class="button-primary">Anzeigen</button>
        </form>

        @if ($members->isEmpty())
            <x-empty-state>Keine Mitglieder gefunden.</x-empty-state>
        @else
            <ul class="m-0 grid list-none gap-4 p-0 sm:grid-cols-2 nav:grid-cols-3" data-test="member-list">
                @foreach ($members as $member)
                    @php($avatar = ProfilePresenter::avatar($member, 'thumb'))
                    <li class="flex items-center gap-3 rounded border border-line bg-surface p-3">
                        @if ($avatar !== null)
                            <img src="{{ $avatar }}" alt="" width="48" height="48" loading="lazy" class="size-12 shrink-0 rounded-full object-cover">
                        @else
                            <span aria-hidden="true" class="inline-flex size-12 shrink-0 items-center justify-center rounded-full bg-accent-soft text-xl font-bold text-accent">{{ ProfilePresenter::initial($member->name) }}</span>
                        @endif
                        <span class="flex min-w-0 flex-col">
                            <a href="{{ $member->profileUrl() }}" class="truncate font-semibold">{{ $member->name }}</a>
                            <span class="text-sm text-muted">{{ ProfilePresenter::rank($member) }}</span>
                        </span>
                    </li>
                @endforeach
            </ul>
            {{ $members->links() }}
        @endif
    </div>
</x-layouts.community>
