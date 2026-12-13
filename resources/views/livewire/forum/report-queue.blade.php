{{-- Meldeliste der Moderation: offene Meldungen aus den moderierten Foren, älteste zuerst.
     Auszug und Grund sind Klartext (escaped). --}}
<div class="flex flex-col gap-8" data-test="report-queue">
    <header class="forum-head">
        <div class="flex min-w-0 flex-col gap-1">
            <h1 class="m-0 text-4xl nav:text-5xl">Meldungen</h1>
            <p class="m-0 text-muted">Offene Meldungen aus den Foren, die du moderierst. Die älteste steht oben.</p>
        </div>
        @if ($reports->total() > 0)
            <p class="forum-count m-0"><strong>{{ number_format($reports->total(), 0, ',', '.') }}</strong> offen</p>
        @endif
    </header>

    {{-- Bleibt als Live-Region stehen; leer nimmt sie keinen Abstand ein. --}}
    <div aria-live="polite" class="empty:-mt-8">@if ($status)<p class="m-0 rounded border border-accent bg-accent-soft p-4 font-semibold text-text" role="status" data-test="report-status">{{ $status }}</p>@endif</div>

    @if ($reports->isEmpty())
        <x-empty-state>Keine offenen Meldungen.</x-empty-state>
    @else
        <ol class="m-0 flex list-none flex-col gap-6 p-0" data-test="report-list">
            @foreach ($reports as $report)
                @php
                    $post = $report->post;
                    $label = $post->authorLabel();
                    $member = $post->authorProfileUrl() !== null ? $post->author : null;
                @endphp
                <li class="forum-report-item" wire:key="report-{{ $report->id }}" data-test="report">
                    <article aria-labelledby="report-{{ $report->id }}-title">
                        <header class="forum-report-head">
                            <span class="forum-status" aria-hidden="true"><x-heroicon-s-flag /></span>
                            <div class="flex min-w-0 flex-col gap-1">
                                <h2 id="report-{{ $report->id }}-title" class="forum-thread-title">
                                    <a href="{{ $post->url() }}">{{ $post->thread->title }}</a>
                                </h2>
                                <p class="forum-thread-meta">
                                    <span class="forum-badge"><x-heroicon-o-folder aria-hidden="true" class="size-3.5" />{{ $post->thread->forum->name }}</span>
                                    <span>
                                        gemeldet von {{ $report->reporter->displayName() }}
                                        am <time datetime="{{ $report->created_at->toIso8601String() }}">{{ $report->created_at->locale('de')->isoFormat('D. MMMM YYYY, HH:mm') }}</time>
                                    </span>
                                </p>
                            </div>
                        </header>

                        <div class="forum-report-body">
                            <figure class="forum-report-post m-0">
                                <figcaption class="forum-report-author">
                                    <x-forum.avatar :user="$member" :label="$label" :size="32" />
                                    <span>Beitrag von <strong>{{ $label }}</strong></span>
                                </figcaption>
                                <blockquote class="forum-report-excerpt m-0">{{ \App\View\Excerpt::from($post->body, 200) ?? 'Beitrag ohne Text' }}</blockquote>
                            </figure>
                            <div class="forum-report-reason">
                                <h3 class="m-0 text-sm font-semibold text-text2">Grund der Meldung</h3>
                                <p class="m-0 whitespace-pre-line break-words">{{ $report->reason }}</p>
                            </div>
                        </div>

                        <footer class="forum-post-foot">
                            <a href="{{ $post->url() }}" class="button-ghost">
                                <x-heroicon-o-arrow-top-right-on-square aria-hidden="true" class="size-5" />
                                Zum Beitrag
                            </a>
                            <button type="button" class="button-ghost" wire:click="dismiss({{ $report->id }})" wire:loading.attr="disabled" data-test="report-dismiss">
                                <x-heroicon-o-x-mark aria-hidden="true" class="size-5" />
                                Verwerfen
                            </button>
                            <button type="button" class="button-primary gap-2" wire:click="resolve({{ $report->id }})" wire:loading.attr="disabled" data-test="report-resolve">
                                <x-heroicon-m-check aria-hidden="true" class="size-5" />
                                Erledigt
                            </button>
                        </footer>
                    </article>
                </li>
            @endforeach
        </ol>

        {{ $reports->links() }}
    @endif
</div>
