{{-- Abschnitt „Umfrage“ im Profil eines offenen Profils: die aktuelle Umfrage und der Link zum Archiv. $currentPoll, $profile['url']. --}}
<section class="forum-panel" aria-labelledby="member-poll-heading" data-test="member-poll">
    <h2 id="member-poll-heading" class="forum-panel-head">
        <x-heroicon-o-chart-bar aria-hidden="true" class="size-6" />
        Umfrage
    </h2>
    <div class="rating-body">
        <p class="m-0 font-semibold [overflow-wrap:anywhere]"><a href="{{ $currentPoll->url() }}" data-test="member-poll-link">{{ $currentPoll->title }}</a></p>
        <p class="m-0"><a href="{{ $profile['url'].'/umfragen' }}" class="font-semibold" data-test="member-poll-all">Alle Umfragen</a></p>
    </div>
</section>
