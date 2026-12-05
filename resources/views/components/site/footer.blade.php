@props([
    'bare' => false,
])
@php
    use App\Models\Page;
    use App\Routing\ContentUrl;
    use App\Support\SiteCache;
@endphp
<footer class="surface-dark site-footer border-t border-[#1f2b38] bg-band2 text-muted2">
    <div class="container-site grid grid-cols-[repeat(auto-fit,minmax(200px,1fr))] gap-8 py-12">
        <div class="flex flex-col gap-2.5">
            <span class="font-display text-4xl leading-none font-bold tracking-[0.04em] text-text">{{ config('stvc.site.name') }}</span>
            <p class="m-0">{{ config('stvc.site.long_name') }}. {{ config('stvc.site.tagline') }}</p>
        </div>

        <nav aria-label="Ressorts" class="flex flex-col gap-2">
            <h2 class="m-0 text-xl font-semibold">Ressorts</h2>
            <ul class="m-0 flex list-none flex-col gap-2 p-0">
                <li><a href="{{ ContentUrl::overview('series') }}" class="text-text3 hover:text-link-hover">Serien</a></li>
                <li><a href="{{ ContentUrl::overview('magazine') }}" class="text-text3 hover:text-link-hover">Magazin</a></li>
                <li><a href="{{ ContentUrl::overview('archive') }}" class="text-text3 hover:text-link-hover">Archiv</a></li>
            </ul>
        </nav>

        {{-- Seiten aus der Datenbank; im bare-Modus (5xx) entfällt die Liste. --}}
        @unless ($bare)
            <nav aria-label="Intern" class="flex flex-col gap-2">
                <h2 class="m-0 text-xl font-semibold">Intern</h2>
                <ul class="m-0 flex list-none flex-col gap-2 p-0">
                    @foreach (SiteCache::remember('footer.pages', fn () => Page::footer()->get(['id', 'title', 'slug'])) as $footerPage)
                        <li><a href="{{ ContentUrl::for($footerPage) }}" class="text-text3 hover:text-link-hover">{{ $footerPage->title }}</a></li>
                    @endforeach
                    <li><a href="{{ ContentUrl::overview('team') }}" class="text-text3 hover:text-link-hover">Team</a></li>
                </ul>
            </nav>
        @endunless
    </div>
</footer>
