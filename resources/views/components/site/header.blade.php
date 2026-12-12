<header class="surface-dark site-header bg-band2 text-text">
    <div class="site-topbar">
        <div class="container-site flex min-h-11 flex-wrap items-center justify-between gap-x-6 gap-y-2 py-1.5">
            <span>Willkommen im {{ config('stvc.site.name') }}</span>
            <div class="flex items-center gap-4">
                <x-site.user-menu variant="bar" class="hidden nav:flex" />
                <x-site.theme-toggle />
            </div>
        </div>
    </div>

    <div class="site-banner">
        <svg aria-hidden="true" viewBox="0 0 1200 160" preserveAspectRatio="xMidYMid slice" class="absolute inset-0 h-full w-full">
            <circle cx="1010" cy="470" r="400" fill="none" stroke="#2D4A6B" stroke-width="1.5" />
            <circle cx="1010" cy="470" r="352" fill="none" stroke="#1E3550" stroke-width="1" />
        </svg>
        <div class="container-site relative flex items-center justify-between gap-4 py-3 nav:py-6">
            <a href="{{ \App\Routing\ContentUrl::overview('home') }}" class="block w-full max-w-[13rem] leading-none nav:max-w-[32rem]">
                <span class="visually-hidden">{{ config('stvc.site.name') }} {{ config('stvc.site.long_name') }}, zur Startseite</span>
                <svg aria-hidden="true" viewBox="0 0 600 128" class="block h-auto w-full">
                    <defs>
                        <linearGradient id="stvc-metal" x1="0" y1="0" x2="0" y2="1">
                            <stop offset="0" stop-color="#FFFFFF" /><stop offset="0.5" stop-color="#D3DCE4" /><stop offset="0.52" stop-color="#9AABBC" /><stop offset="1" stop-color="#E4EBF1" />
                        </linearGradient>
                        <radialGradient id="stvc-planet" cx="0.35" cy="0.3" r="0.8">
                            <stop offset="0" stop-color="#2E5A86" /><stop offset="0.6" stop-color="#13263C" /><stop offset="1" stop-color="#0A1420" />
                        </radialGradient>
                        <linearGradient id="stvc-vec" x1="0" y1="1" x2="1" y2="0">
                            <stop offset="0" stop-color="#FF9900" stop-opacity="0" /><stop offset="0.55" stop-color="#FF9900" /><stop offset="1" stop-color="#F4B40D" />
                        </linearGradient>
                    </defs>
                    <g transform="translate(64 64)">
                        <ellipse rx="54" ry="20" transform="rotate(-24)" fill="none" stroke="#2D4A6B" stroke-width="1.5" />
                        <circle r="30" fill="url(#stvc-planet)" />
                        <path d="M -21 -21 A 30 30 0 0 1 26 -15" fill="none" stroke="#99CCFF" stroke-width="2" stroke-linecap="round" opacity="0.85" />
                        <path d="M -46 40 L 34 -40" stroke="url(#stvc-vec)" stroke-width="4" stroke-linecap="round" />
                        <path d="M 14 -42 L 38 -44 L 36 -20" fill="none" stroke="#F4B40D" stroke-width="4" stroke-linecap="round" stroke-linejoin="round" />
                    </g>
                    <text x="138" y="84" font-family="'Barlow Condensed', sans-serif" font-weight="700" font-size="76" letter-spacing="5" fill="url(#stvc-metal)">STVC</text>
                    <text x="141" y="108" font-family="Barlow, sans-serif" font-weight="600" font-size="12.5" letter-spacing="4.4" fill="#A9B8C5">STAR TREK VOYAGER CENTER</text>
                    <text x="584" y="108" text-anchor="end" font-family="'Barlow Condensed', sans-serif" font-weight="600" font-size="14" letter-spacing="3" fill="#F4B40D">SEIT 2000</text>
                </svg>
            </a>

            <button type="button" class="menu-button button-ghost shrink-0" data-menu-button aria-expanded="false" aria-controls="site-menu">
                <svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 7h16M4 12h16M4 17h10" /></svg>
                <span>Menü</span>
            </button>
        </div>
    </div>

    <div id="site-menu" class="site-menu">
        <div class="container-site flex flex-col gap-4 py-4 nav:flex-row nav:items-center nav:justify-between nav:gap-6 nav:py-0">
            <x-site.nav class="nav:order-1" />
            <x-site.search-form id="site-search" class="nav:order-2 nav:w-80 nav:shrink-0 nav:py-2" />
            <x-site.user-menu variant="menu" class="nav:hidden" />
        </div>
    </div>
</header>
