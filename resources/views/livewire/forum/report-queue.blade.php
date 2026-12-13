{{-- Meldeliste der Moderation: offene Meldungen aus den moderierten Foren, älteste zuerst.
     Auszug und Grund sind Klartext (escaped). --}}
<div class="flex flex-col gap-8" data-test="report-queue">
    <header class="flex flex-col gap-2">
        <h1 class="m-0 text-4xl nav:text-5xl">Meldungen</h1>
        <p class="m-0 text-lg text-muted">Offene Meldungen aus den Foren, die du moderierst.</p>
    </header>

    <div aria-live="polite">
        @if ($status)
            <p class="m-0 rounded border border-accent bg-accent-soft p-4 font-semibold text-text" role="status" data-test="report-status">{{ $status }}</p>
        @endif
    </div>

    @if ($reports->isEmpty())
        <x-empty-state>Keine offenen Meldungen.</x-empty-state>
    @else
        <ol class="m-0 flex list-none flex-col gap-6 p-0" data-test="report-list">
            @foreach ($reports as $report)
                @php($post = $report->post)
                <li class="forum-report-item" wire:key="report-{{ $report->id }}" data-test="report">
                    <article class="flex flex-col gap-3" aria-labelledby="report-{{ $report->id }}-title">
                        <header class="flex flex-col gap-1">
                            <h2 id="report-{{ $report->id }}-title" class="m-0 text-xl">
                                <a href="{{ $post->url() }}">{{ $post->thread->title }}</a>
                            </h2>
                            <p class="m-0 text-sm text-muted">
                                Beitrag von {{ $post->authorLabel() }},
                                gemeldet von {{ $report->reporter->displayName() }}
                                am <time datetime="{{ $report->created_at->toIso8601String() }}">{{ $report->created_at->locale('de')->isoFormat('D. MMMM YYYY, HH:mm') }}</time>
                            </p>
                        </header>
                        <blockquote class="forum-report-excerpt m-0">{{ \App\View\Excerpt::from($post->body, 200) ?? 'Beitrag ohne Text' }}</blockquote>
                        <div class="flex flex-col gap-1">
                            <h3 class="m-0 text-sm font-semibold text-text2">Grund der Meldung</h3>
                            <p class="m-0 whitespace-pre-line break-words">{{ $report->reason }}</p>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <a href="{{ $post->url() }}" class="button-ghost">Zum Beitrag</a>
                            <button type="button" class="button-primary" wire:click="resolve({{ $report->id }})" wire:loading.attr="disabled" data-test="report-resolve">Erledigt</button>
                            <button type="button" class="button-ghost" wire:click="dismiss({{ $report->id }})" wire:loading.attr="disabled" data-test="report-dismiss">Verwerfen</button>
                        </div>
                    </article>
                </li>
            @endforeach
        </ol>

        {{ $reports->links() }}
    @endif
</div>
