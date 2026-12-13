{{-- Autorenspalte eines Beitrags ($post mit author.media geladen). Avatar, Rang und Zahlen nur bei Mitgliedern mit Profil.
     $isThreadAuthor: Kennzeichen „Themenautor“; $postCount: sichtbare Beiträge des Autors oder null. --}}
@php
    $label = $post->authorLabel();
    $profileUrl = $post->authorProfileUrl();
    $member = $profileUrl !== null ? $post->author : null;
    $online = $member?->last_seen_at !== null && $member->last_seen_at->greaterThan(now()->subMinutes(5));
    $since = $member?->legacy_registered_at ?? $member?->created_at;
@endphp
<aside class="forum-post-aside" data-test="post-author" aria-label="Autor">
    <span class="forum-post-portrait">
        <x-forum.avatar :user="$member" :label="$label" :size="96" />
        @if ($online)
            <span class="forum-badge forum-badge-online">Online</span>
        @endif
    </span>
    <span class="forum-post-who">
        @if ($profileUrl !== null)
            <a href="{{ $profileUrl }}" class="forum-post-name">{{ $label }}</a>
            <span class="forum-post-rank">{{ \App\Members\ProfilePresenter::rank($member) }}</span>
        @else
            <span class="forum-post-name">{{ $label }}</span>
        @endif
        @if ($isThreadAuthor)
            <span class="forum-badge forum-badge-author">Themenautor</span>
        @endif
    </span>
    @if ($member !== null)
        <dl class="forum-post-facts">
            @if ($postCount !== null)
                <div><dt>Beiträge</dt><dd>{{ number_format($postCount, 0, ',', '.') }}</dd></div>
            @endif
            @if ($since !== null)
                <div><dt>Dabei seit</dt><dd>{{ $since->locale('de')->isoFormat('MMM YYYY') }}</dd></div>
            @endif
        </dl>
    @endif
</aside>
