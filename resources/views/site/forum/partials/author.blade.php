{{-- Autorenblock eines Beitrags ($post mit author.media geladen). Avatar und Rang nur bei Mitgliedern mit Profil. --}}
@php
    $label = $post->authorLabel();
    $profileUrl = $post->authorProfileUrl();
    $member = $profileUrl !== null ? $post->author : null;
    $avatar = $member !== null ? \App\Members\ProfilePresenter::avatar($member, 'thumb') : null;
@endphp
<div class="forum-author" data-test="post-author">
    @if ($member !== null)
        @if ($avatar !== null)
            <img src="{{ $avatar }}" alt="" width="48" height="48" loading="lazy" class="size-12 shrink-0 rounded-full object-cover">
        @else
            <span aria-hidden="true" class="inline-flex size-12 shrink-0 items-center justify-center rounded-full bg-accent-soft text-xl font-bold text-accent">{{ \App\Members\ProfilePresenter::initial($label) }}</span>
        @endif
    @endif
    <span class="flex min-w-0 flex-col">
        @if ($profileUrl !== null)
            <a href="{{ $profileUrl }}" class="font-semibold [overflow-wrap:anywhere]">{{ $label }}</a>
            <span class="text-sm text-muted">{{ \App\Members\ProfilePresenter::rank($member) }}</span>
        @else
            <span class="font-semibold [overflow-wrap:anywhere]">{{ $label }}</span>
        @endif
    </span>
</div>
