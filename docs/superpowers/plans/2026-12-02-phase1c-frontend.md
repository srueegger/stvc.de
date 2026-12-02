# Phase 1c: Öffentliches Frontend – Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Die komplette öffentliche Seite von stvc.de für Phase 1: alle Seitentypen aus Spec §5.7 auf Basis der importierten Inhalte, im Design des Claude-Design-Entwurfs, barrierefrei (WCAG 2.1 AA, hell und dunkel), mit funktionierenden alten Links, Suche und SEO.

**Architecture:** Serverseitig gerenderte Blade-Seiten über einladbare Controller unter `App\Http\Controllers\Site`, Livewire nur für Magazin-Filter und Suche. Alle Inhalts-URLs kommen aus `App\Routing\ContentUrl`; ein `App\Routing\ContentResolver` findet zu jedem solchen Pfad das Modell und entscheidet „öffentlich ja/nein“ – Controller, Weiterleitungs-Fallback und Linkprüfung nutzen ihn gemeinsam. Weiterleitungen werden beim 404 im Exception-Renderer ausgewertet. Design-Tokens aus dem Entwurf als CSS-Variablen (hell/dunkel) im Tailwind-4-Theme, Schriften lokal über `@fontsource`. Jede Seite hat Feature-Tests und einen Pest-Browser-Test mit Barrierefreiheitsprüfung in beiden Modi; die CI bekommt dafür den Pflicht-Job `browser`.

**Tech Stack:** Laravel 13, PHP 8.4, Filament 5, Livewire 4 (über Filament vorhanden), Pest 4 + `pestphp/pest-plugin-browser` (Playwright, axe), Tailwind CSS 4, Vite 8, `@fontsource/barlow`, `@fontsource/barlow-condensed`, Laravel Scout + Meilisearch, spatie/laravel-medialibrary, MariaDB 11.4 (ddev), GitHub Actions.

**Spec:** `docs/superpowers/specs/2026-12-01-stvc-relaunch-phase1-design.md` (§5.1, 5.2, 5.6, 5.7, 5.8) · Entscheidungen: `docs/superpowers/specs/2026-12-02-phase1c-frontend-entscheidungen.md` · Übergaben: `docs/superpowers/notes/2026-12-01-phase1a-uebergaben.md`, `docs/superpowers/notes/2026-12-02-phase1b-uebergaben.md` (je Abschnitt „Plan 1c“)

## Global Constraints

- **URLs exakt nach `App\Routing\ContentUrl`.** Links auf Inhalte nur über `ContentUrl::for()/overview()/articleType()` und die in Task 3/4 ergänzten Methoden, nie von Hand zusammengesetzt. Bestehende Pfade dürfen nicht geändert, nur ergänzt werden.
- **Nur Veröffentlichtes ist öffentlich:** `Publishable` nur mit `published()`-Scope (Status `published` und `published_at <= now()`), Serien nur `is_visible`, `Page` nur `is_published`. Direktaufruf von Unveröffentlichtem → 404. Entscheidung „öffentlich?“ immer über `ContentResolver::isPublic()`.
- **Kommentare werden nie angezeigt** (auch nicht `Comment::visible()`): kein Template liest `comments`.
- **Plain-Text immer escaped** (`{{ }}`); Zeilenumbrüche nur als `{!! nl2br(e($text)) !!}`. Rich-Text (`body`, `content`, `critique`, `verdict`, `description`, `bio`, `biography_*`) nur über `<x-rich-text :html="…"/>` (ruft `HtmlSanitizer::clean()`). JSON-LD nur mit `json_encode(…, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)`.
- **Externe Links nur `http`/`https`** (z. B. `source_url`, Review-Detail `website`), mit `rel="noopener nofollow"`; andere Schemata werden als Text ausgegeben.
- **Keine Drittanbieter-Ressourcen:** keine CDNs, keine Google/Bunny-Fonts, keine Tracker, keine Einbettungen. Schriften nur `@fontsource/barlow` (400, 500, 600, 700) und `@fontsource/barlow-condensed` (600, 700), von Vite gebündelt, `font-display: swap`.
- **WCAG 2.1 AA** in hell und dunkel: jeder Seitentyp hat einen Browser-Test mit `assertAccessible()` (Task 1); sichtbarer Fokus, Skip-Link, Landmarks, `lang="de"`, eine `h1` pro Seite, Bilder mit Alt-Text (Bildunterschrift, sonst Titel), dekorative Grafik `aria-hidden="true"`.
- **Keine redaktionellen Inhalte im Template:** Texte, die die Redaktion ändern soll (Intern-Seiten, Community-Kasten), liegen in der DB (`Page`). Im Template stehen nur UI-Beschriftungen (Navigation, Überschriften von Bereichen, Leerzustände). Site-Name/Claim in `config('stvc.site')`.
- **Keine N+1-Abfragen auf Listen:** jede Liste hat einen Test mit `assertQueryCountStable()` (Task 2). Bilder in Listen nur mit `->with('media')`, Episoden-Links mit `->with(['series', 'season'])`, Charakter-Links mit `->with('series')`.
- **Bilder:** nur über `App\Support\MediaUrls` / `<x-media.image>` / `<x-media.cover>`; Conversion nur, wenn `hasGeneratedConversion()` (sonst Original – GIFs und noch nicht erzeugte Varianten). Keine kopierten Altgrafiken als Platzhalter.
- **Sortierung immer mit Tiebreaker** (`…, id` bzw. Serien `sort, title`); `Series::characters()` ist ungeordnet → explizit `orderBy('characters.sort')->orderBy('characters.name')`.
- **Datum deutsch** (`isoFormat('D. MMMM YYYY')`, Locale `de`) in `<time datetime="Y-m-d">`; Zahlen über `Number::format(…, locale: 'de')`.
- **Tests:** synthetische Factories, nie echte Daten. Feature-Tests unter `tests/Feature/Site`, Browser-Tests unter `tests/Browser`. `ddev composer check` (Lint, Larastan Stufe 6 ohne Baseline, Tests, Browser-Tests) und alle CI-Jobs (`lint`, `analyse`, `test`, `audit`, `build`, `browser`) bleiben grün.
- Lokal alles über ddev (`ddev exec …`, `ddev composer …`, `ddev npm …`).
- Commit-Messages deutsch, ohne jeden Hinweis auf KI/Claude, kein Co-Authored-By. Commits signiert (1Password); hängt die Signatur, einmal wiederholen, nie unsigniert committen.
- `DATEN/` wird nie committet; nichts daraus ins Repo kopieren (nur Tokens/Layout-Ideen übernehmen), keine Personendaten aus dem Entwurf (Footer-Namen) übernehmen.

## Review Focus

1. **Alte URL-Varianten** – Gross-/Kleinschreibung, angehängter Slash, URL-kodierte Umlaute (`%FC`, `%C3%BC`), fremde Zusatzparameter, `index.php`, unbekannte Altpfade unter bekannten Altordnern: Besucher erwarten die passende neue Seite, nie 404. Tests in Task 3 (Schritt 1, „url variants“).
2. **Riesige Listen und Pagination-Grenzen** – 2'729 News, `?page=99999`, `?page=abc`, `?page=-1`: Besucher erwarten eine kurze, bedienbare Seitennavigation und bei ungültiger Seite 404 bzw. Seite 1, keinen Fehler 500. Tests in Task 9 und Task 12.
3. **Fehlende oder sonderbare Bilder** – kein Titelbild (~200 News), GIF ohne Varianten, Bild, dessen Varianten in der Queue noch nicht erzeugt sind, Bild ohne Bildunterschrift: erwartet wird immer ein sichtbares, nicht kaputtes Bild bzw. der gestaltete Platzhalter und ein sinnvoller Alt-Text. Tests in Task 2 (`MediaUrlsTest`).
4. **Sehr lange Titel/Wörter, Umlaute, Sonderzeichen** – lange zusammengesetzte Wörter auf 375 px Breite, `&`, Anführungszeichen, `ß`: kein horizontales Scrollen, keine doppelt escapten Entities (`&amp;amp;`). Tests in Task 2 (CSS-Regel) und Task 10 (Browser, Mobilbreite).
5. **Leere Zustände** – Serie ohne Staffeln/Episoden, Rubrik ohne Artikel, Filter ohne Treffer, leere Suche, Archivbereich ohne Seiten, Team ohne öffentliche Autoren: erwartet wird ein freundlicher Hinweis statt leerer Fläche oder Fehler. Tests je Task (Schritt „empty state“ in Tasks 5–13).

---

## Architektur-Referenz (für alle Tasks)

### Routen (`routes/web.php`, Reihenfolge = Registrierungsreihenfolge)

| Name | Pfad | Controller / Komponente | View |
|---|---|---|---|
| `home` | `/` | `Site\HomeController` | `site/home` |
| `series.index` | `/serien` | `Site\SeriesIndexController` | `site/series/index` |
| `series.show` | `/serien/{series}` | `Site\SeriesController` | `site/series/show` |
| `series.gallery` | `/serien/{series}/galerie` | `Site\SeriesGalleryController` | `site/series/gallery` |
| `series.characters` | `/serien/{series}/charaktere` | `Site\CharacterIndexController` | `site/characters/index` |
| `series.character` | `/serien/{series}/charaktere/{character}` | `Site\CharacterController` | `site/characters/show` |
| `series.season` | `/serien/{series}/staffel-{season}` (`season` = `\d+`) | `Site\SeasonController` | `site/series/season` |
| `series.episode` | `/serien/{series}/staffel-{season}/{episode}` | `Site\EpisodeController` | `site/episodes/show` |
| `series.film` | `/serien/{series}/{episode}` | `Site\EpisodeController` | `site/episodes/show` |
| `magazine.index` | `/magazin` | `Site\MagazineController` → `<livewire:magazine-list>` | `site/magazine/index` |
| `magazine.type` | `/magazin/{type}` (`news\|kolumnen\|rezensionen\|specials`) | `Site\MagazineController` | `site/magazine/index` |
| `magazine.article` | `/magazin/{type}/{year}/{article}` (`year` = `\d{4}`) | `Site\ArticleController` | `site/magazine/article` |
| `archive.index` | `/archiv` | `Site\ArchiveIndexController` | `site/archive/index` |
| `archive.section` | `/archiv/{section}` | `Site\ArchiveSectionController` | `site/archive/section` |
| `archive.page` | `/archiv/{section}/{page}` | `Site\ArchivePageController` | `site/archive/page` |
| – | `/autoren` | `Route::permanentRedirect` → `/team` | – |
| `authors.show` | `/autoren/{author}` | `Site\AuthorController` | `site/authors/show` |
| `team` | `/team` | `Site\TeamController` | `site/team` |
| `search` | `/suche` | `Site\SearchController` → `<livewire:site-search>` | `site/search` |
| `sitemap` | `/sitemap.xml` | `Site\SitemapController` | `site/sitemap` (XML) |
| `robots` | `/robots.txt` | Closure in `routes/web.php` (Text) | – |
| `preview.article` | `/vorschau/artikel/{article}` (signed, besteht) | `Preview\ArticlePreviewController` | `site/magazine/article` |
| `pages.show` | `/{page}` (`[a-z0-9-]+`, **zuletzt** registriert) | `Site\PageController` | `site/page` |

Alle Routparameter sind Strings (keine Route-Model-Bindung); Controller holen Modelle über `ContentResolver` und rufen `abort_unless($model !== null && $resolver->isPublic($model), 404)`.

### Gemeinsame Bausteine

- Layout `resources/views/components/layouts/site.blade.php` (`<x-layouts.site :meta="$meta" :bare="false">`), Teile unter `resources/views/components/site/` (`header`, `nav`, `footer`, `theme-toggle`, `search-form`).
- Anonyme Komponenten: `x-breadcrumbs`, `x-rich-text`, `x-media.image`, `x-media.cover`, `x-media.placeholder`, `x-article.card`, `x-episode.row`, `x-rating`, `x-review.box`, `x-empty-state`, `x-section-heading`.
- Pagination-View `resources/views/pagination/site.blade.php` (in `AppServiceProvider::boot()` per `Paginator::defaultView()` gesetzt), immer `->onEachSide(1)`.
- Konfiguration `config/stvc.php` (Task 2 ff.):
  - `site.name` = `'STVC'`, `site.long_name` = `'Star Trek Voyager Center'`, `site.tagline` = `'Ein ehrenamtliches Fanprojekt seit 2000.'`, `site.description` (Meta-Beschreibung Startseite)
  - `legacy_site_url` ← `STVC_LEGACY_SITE_URL` (Default `null`)
  - `redirects.count_hits` = `true`
  - `review_scales` = `['film' => 5, 'game' => 4]`
  - `per_page` = `['magazine' => 24, 'author' => 20, 'archive' => 50, 'gallery' => 48]`
  - `search` = `['per_type' => 10, 'min_length' => 2]`

### Design-Tokens aus dem Entwurf (Werte für `resources/css/app.css`)

Standard (kein `data-theme`, keine Präferenz) ist **dunkel**; hell bei `prefers-color-scheme: light` (sofern nicht `[data-theme="dark"]`) oder `[data-theme="light"]`.

| Token | dunkel | hell |
|---|---|---|
| `--bg` / `--surface` / `--raised` | `#0F1823` / `#1B2633` / `#233040` | `#E9EDF1` / `#FFFFFF` / `#F1F4F7` |
| `--band` / `--band2` | `#131E2A` / `#0B121B` | `#DDE3E9` / `#D2D9E1` |
| `--line` / `--line2` / `--line3` / `--line4` | `#2A3747` / `#2F3E50` / `#33445A` / `#45566A` | `#D3DAE2` / `#C7D0DA` / `#B7C2CE` / `#97A5B4` |
| `--text` / `--text2` / `--text3` | `#EEF3F7` / `#DCE4EB` / `#C3CFD9` | `#13202D` / `#1F2D3B` / `#334354` |
| `--muted` / `--muted2` / `--muted3` / `--kicker` | `#B4C2CD` / `#A9B8C5` / `#8C9CAC` / `#8A9BAD` | `#435365` / `#4E5E6E` / `#5E6B78` / `#5A6B7C` |
| `--link` / `--link-hover` | `#99CCFF` / `#FFFFFF` | `#1E5A96` / `#0B3866` |
| `--accent` / `--accent-bg` / `--on-accent` / `--accent-soft` | `#FF9900` / `#FF9900` / `#0F1823` / `#2A2418` | `#A35200` / `#FF9900` / `#0F1823` / `#FFEBD1` |
| `--gold` / `--tick` | `#F4B40D` / `#FF9900` | `#7A5A00` / `#E08500` |
| `--ph` / `--ph-fg` | `#22303F` / `#6F8297` | `#D9E0E7` / `#7C8C9C` |
| `--field` / `--input-line` | `#0F1823` / `#3A4A5C` | `#FFFFFF` / `#A9B5C2` |
| `--strip` / `--strip-text` | `linear-gradient(180deg,#3A4A5D 0%,#27343F 55%,#1F2A36 100%)` / `#EEF3F7` | `linear-gradient(180deg,#FFFFFF 0%,#EDF1F5 55%,#DFE5EC 100%)` / `#13202D` |

Layout-Muster aus dem Entwurf: Inhaltsbreite `max-width: 1200px`, Seitenrand 24 px (mobil 16 px); Fliesstext Barlow 15–17 px; Überschriften/Kicker Barlow Condensed 600/700, Kicker in Versalien mit `letter-spacing: .08em`; Radien 3–4 px; Kartenraster `repeat(auto-fill, minmax(260px, 1fr))`; zweispaltig Inhalt + Seitenleiste ab Desktop. Kopf: schmales Band (`--band2`) mit Theme-Umschalter, Banner mit Sternenfeld-Hintergrund (CSS-Gradients, keine Bilddatei) und Wortmarke „STVC“, darunter Hauptnavigation; unter 760 px Menü-Button mit ausklappendem Bereich (Suchformular + Navigation). Episodenguide: Staffel-Reiter als Raster, Episodenliste, Seitenleiste „Zur Serie“ mit `dl`. Episode: Kasten „Episodendaten“ (`dl`), Kasten „Erstausstrahlung“. Nicht übernehmen: Community-Leiste, TV-Guide, Umfrage, Spenden, „Cookie Einstellungen“.

---

### Task 1: Browser-Tests, Barrierefreiheitsprüfung und CI-Job `browser`

**Files:**
- Modify: `composer.json`, `composer.lock` (dev: `pestphp/pest-plugin-browser`; Skripte), `package.json`, `package-lock.json` (dev: `playwright`, exakte Version), `phpunit.xml` (Testsuite `Browser`), `tests/Pest.php`, `.gitignore` (`tests/Browser/Screenshots/`), `.github/workflows/ci.yml`, `.github/rulesets/main.json`, `README.md`
- Create: `.ddev/web-build/Dockerfile.playwright`, `.ddev/config.yaml` (`web_environment`), `tests/Browser/SmokeTest.php`

**Interfaces:**
- Produces:
  - Testsuite `Browser` (`tests/Browser`); `pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Browser')`.
  - Pest-Helfer in `tests/Pest.php`: `assertAccessible(string $path): void` – besucht `$path` je einmal mit `->inLightMode()` und `->inDarkMode()` und prüft `->assertNoJavaScriptErrors()->assertNoAccessibilityIssues()` (Standardstufe: kritisch + schwerwiegend, enthält Farbkontrast).
  - Composer-Skripte: `test` = `config:clear` + `php artisan test --testsuite=Unit,Feature` (Zusatzargumente werden weiter durchgereicht), `test:browser` = `config:clear` + `npm run build` + `php artisan test --testsuite=Browser`, `check` = `@lint`, `@analyse`, `@test`, `@test:browser`.
  - CI-Job `browser` (Job-ID und `name:` = `browser`), im Ruleset Pflicht.

- [ ] **Step 1:** `ddev composer require --dev pestphp/pest-plugin-browser` und `ddev npm install --save-dev --save-exact playwright`.
- [ ] **Step 2:** ddev: `.ddev/web-build/Dockerfile.playwright` mit `RUN npx -y playwright install-deps chromium` (nur Systemabhängigkeiten); in `.ddev/config.yaml` `web_environment: [PLAYWRIGHT_BROWSERS_PATH=/var/www/html/node_modules/.playwright]` (liegt in ignoriertem `node_modules`, übersteht Neustarts). `ddev restart && ddev exec npx playwright install chromium`.
- [ ] **Step 3: Failing Test** – `tests/Browser/SmokeTest.php`:

```php
it('renders the health page without accessibility issues', function () {
    visit('/up')->assertSee('Application up');
    assertAccessible('/up');
});
```
- [ ] **Step 4:** `ddev exec ./vendor/bin/pest tests/Browser` → FAIL (Suite/Helper fehlt).
- [ ] **Step 5:** `phpunit.xml` (Testsuite `Browser`), `tests/Pest.php` (Bindung + `assertAccessible`), Composer-Skripte, `.gitignore` ergänzen.
- [ ] **Step 6:** `ddev composer test:browser` → PASS; `ddev composer test` → nur Unit/Feature, Anzahl wie vorher (Browser-Suite nicht enthalten); `ddev composer check` → grün.
- [ ] **Step 7:** CI-Job `browser` in `ci.yml`: MariaDB-Service und `utf8mb4`-Schritt wie `test`; `setup-php` (wie `test`), `composer-install`, `setup-node` (`NODE_VERSION`, npm-Cache), `npm ci`, `npx playwright install --with-deps chromium`, `.env` + `key:generate`, `composer test:browser`; bei Fehlschlag `actions/upload-artifact@v4` mit `tests/Browser/Screenshots` (`if: failure()`).
- [ ] **Step 8:** `.github/rulesets/main.json`: `{ "context": "browser" }` zu `required_status_checks`. README „Qualitätsprüfungen“: `ddev composer test:browser` in den Befehlsblock, Einrichtung (Step 2, nach jedem `npm ci` erneut `ddev exec npx playwright install chromium`), „sechs Prüfungen“ statt fünf, Satz zu Screenshots als CI-Artefakt.
- [ ] **Step 9: Commit** – `"Browser-Tests mit Barrierefreiheitsprüfung und CI-Job browser"`; pushen, PR gegen `main` öffnen (falls noch keiner offen ist), `gh pr checks --watch` → alle sechs Jobs `pass`.
- [ ] **Step 10:** Ruleset anwenden: `gh api -X PUT repos/srueegger/stvc.de/rulesets/28578342 --input .github/rulesets/main.json` → `required_status_checks` enthält `browser`; `gh pr view --json mergeStateStatus` → `CLEAN`.

### Task 2: Design-Tokens, Schriften, Grundlayout und Fehlerseiten

**Files:**
- Modify: `package.json`, `package-lock.json` (`@fontsource/barlow`, `@fontsource/barlow-condensed`), `vite.config.js` (Bunny-Fonts entfernen), `resources/css/app.css`, `resources/js/app.js`, `config/stvc.php`, `app/Routing/ContentUrl.php` (Overviews), `app/Providers/AppServiceProvider.php`, `tests/Pest.php`
- Create: `app/View/PageMeta.php`, `app/View/Excerpt.php`, `app/Support/MediaUrls.php`, Komponenten unter `resources/views/components/` (`layouts/site`, `site/{header,nav,footer,theme-toggle,search-form}`, `breadcrumbs`, `rich-text`, `media/{image,cover,placeholder}`, `empty-state`, `section-heading`), `resources/views/pagination/site.blade.php`, `resources/views/errors/{404,403,419,500,503}.blade.php`
- Test: `tests/Feature/Site/LayoutTest.php`, `tests/Feature/Site/MediaUrlsTest.php`, `tests/Unit/View/ExcerptTest.php`, `tests/Browser/LayoutTest.php`

**Interfaces:**
- Consumes: `assertAccessible()` (Task 1).
- Produces:
  - `App\View\PageMeta` (`final readonly`): `__construct(string $title, ?string $description = null, ?string $canonical = null, bool $index = true, string $ogType = 'website', ?string $image = null, array $breadcrumbs = [], array $jsonLd = [])`; `$breadcrumbs` = `list<array{label: string, url: string|null}>`, `$jsonLd` = `list<array<string, mixed>>`. `fullTitle(): string` → `"{$title} – STVC"`, für die Startseite (`$title === config('stvc.site.name')`) nur der Name.
  - `<x-layouts.site :meta="PageMeta" :bare="bool">` – `<html lang="de">`, im `<head>` **vor** `@vite` ein Inline-Skript: liest `localStorage['stvc-theme']` (`light`|`dark`), setzt `data-theme` an `<html>`, setzt Klasse `js`; `<title>`, `<meta name="description">`, `<meta name="robots" content="noindex">` wenn `! $meta->index`; Skip-Link „Zum Inhalt springen“ (`data-test="skip-link"`) auf `<main id="inhalt" tabindex="-1">`; sichtbare Brotkrumen aus `$meta->breadcrumbs`; Slot `head` für Zusatz-Meta. `bare` = Fehlerseiten 5xx: keine DB-Abfragen im Layout.
  - Header: Hauptnavigation `<nav aria-label="Hauptnavigation">` mit „Startseite“ (`/`), „Serien“, „Magazin“, „Archiv“, „Suche“; aktiver Eintrag `aria-current="page"` (Präfix-Vergleich des Pfads). Unter 760 px: Button „Menü“ (`aria-expanded`, `aria-controls="site-menu"`), `#site-menu` mit Suchformular und Navigation; ohne JS (keine Klasse `js`) ist `#site-menu` sichtbar.
  - `<x-site.theme-toggle>` (`data-test="theme-toggle"`, ohne JS `hidden`): Text „Hell“/„Dunkel“, `aria-label` „Zum hellen Modus wechseln“/„Zum dunklen Modus wechseln“; Klick schreibt `localStorage['stvc-theme']` und `data-theme`.
  - `<x-site.search-form>`: `<form role="search" method="get" action="{{ ContentUrl::overview('search') }}">`, sichtbares Label „Im STVC suchen“, Feld `name="q"`.
  - Footer: Wortmarke, `config('stvc.site.long_name')` + `site.tagline`, `<nav aria-label="Ressorts">` (Serien, Magazin, Archiv); Slot für „Intern“ (Task 4).
  - `ContentUrl::OVERVIEWS` ergänzt um `'search' => '/suche'`, `'team' => '/team'`.
  - `App\View\Excerpt::from(?string $htmlOrText, int $limit = 160): ?string` – Tags entfernen (wie `PublishedSearchable::plainText`), Entities dekodieren, `Str::squish`, an Wortgrenze kürzen mit `…`; leer → `null`.
  - `App\Support\MediaUrls`: `src(Media $media, string $conversion = 'card'): string` (Conversion-URL nur bei `hasGeneratedConversion`, sonst `getUrl()`), `srcset(Media $media): ?string` (nur erzeugte von `thumb` 320w, `card` 640w, `hero` 1600w; keine → `null`), `alt(Media $media, string $fallback): string` (Custom Property `caption`, sonst `$fallback`).
  - `<x-media.image :media :alt :sizes :eager="false" :conversion="'card'">` (`loading="lazy"` ausser `eager`, `decoding="async"`), `<x-media.cover :model="HasMedia" :label="string" :conversion :sizes :eager>` (Titelbild aus geladener `media`-Relation, sonst Platzhalter), `<x-media.placeholder :label="string">` (Inline-SVG + Text, `aria-hidden="true"`, Farben `--ph`/`--muted`).
  - `<x-rich-text :html="?string">` → `<div class="rich-text">{!! HtmlSanitizer::clean($html) !!}</div>`, nichts bei leer.
  - `<x-breadcrumbs :items>`, `<x-empty-state>{{ $slot }}</x-empty-state>`, `<x-section-heading :level="2">`.
  - CSS-Klassen: `.rich-text` (Typografie für `p, h2–h4, ul, ol, blockquote, a, img { max-width: 100% }`), global `h1, h2, h3, .card-title { overflow-wrap: anywhere; hyphens: auto; }`, Fokus `:focus-visible { outline: 3px solid var(--accent); outline-offset: 2px }`.
  - Pest-Helfer (Feature): `assertQueryCountStable(string $path, Closure $addMore): void` (zählt Abfragen eines `get($path)` per `DB::listen`, führt `$addMore()` aus, zählt erneut, erwartet Gleichheit und Status 200), `xss(): string` = `'<script>alert("x")</script>'`, `assertEscaped(TestResponse $response): void` (enthält `e(xss())`, nicht `xss()`).
  - Feature-Tests laufen mit `$this->withoutVite()` (in `tests/Pest.php` per `beforeEach` für `Feature`); Browser-Tests mit echtem Build.

- [ ] **Step 1: Failing Tests**

```php
// tests/Feature/Site/LayoutTest.php (Träger: 404-Seite)
it('renders the 404 page in the site layout', function () {
    $this->get('/gibt-es-nicht')->assertNotFound()
        ->assertSee('<html lang="de"', false)
        ->assertSee('Zum Inhalt springen')
        ->assertSee('aria-label="Hauptnavigation"', false)
        ->assertSee('action="/suche"', false)
        ->assertSee('Seite nicht gefunden');
});

it('sets the theme before any stylesheet loads', function () {
    $html = $this->get('/gibt-es-nicht')->getContent();
    expect(strpos($html, 'stvc-theme'))->toBeLessThan(strpos($html, '</head>'))
        ->and($html)->not->toMatch('#(fonts\.bunny\.net|fonts\.googleapis\.com|cdn\.)#');
});

it('renders a bare 500 page without touching the database', function () {
    config(['app.debug' => false]);
    Route::get('/_kaputt', fn () => throw new RuntimeException('x'));
    $queries = 0; DB::listen(function () use (&$queries) { $queries++; });
    $this->get('/_kaputt')->assertStatus(500)->assertSee('Zum Inhalt springen');
    expect($queries)->toBe(0);
});
```

```php
// tests/Feature/Site/MediaUrlsTest.php (Storage::fake('public'))
it('uses generated conversions with srcset', function () { /* jpg-Cover → src endet auf -card.webp, srcset enthält 320w, 640w, 1600w */ });
it('falls back to the original for gifs', function () { /* gif → src === getUrl(), srcset null */ });
it('falls back to the original while conversions are pending', function () { /* Conversions manuell als nicht erzeugt markieren (generated_conversions = []) → src === getUrl() */ });
it('takes alt text from the caption, else the fallback', function () { /* caption 'Janeway auf der Brücke' / ohne caption → 'Titel' */ });
```

```php
// tests/Unit/View/ExcerptTest.php
expect(Excerpt::from('<p>Erster &amp; <b>zweiter</b></p><p>Absatz</p>'))->toBe('Erster & zweiter Absatz')
    ->and(Excerpt::from(str_repeat('Wort ', 100), 20))->toBe('Wort Wort Wort Wort…')
    ->and(Excerpt::from('  '))->toBeNull();
```

```php
// tests/Browser/LayoutTest.php
it('is accessible in both themes', fn () => assertAccessible('/gibt-es-nicht'));
it('loads no third-party resources', function () {
    expect(visit('/gibt-es-nicht')->script("performance.getEntriesByType('resource').every(e => new URL(e.name).origin === location.origin)"))->toBeTrue();
});
it('remembers the chosen theme', function () {
    visit('/gibt-es-nicht')->inDarkMode()->click('@theme-toggle')
        ->assertAttribute('html', 'data-theme', 'light')
        ->navigate('/gibt-es-nicht')->assertAttribute('html', 'data-theme', 'light');
});
it('opens the mobile menu', function () {
    visit('/gibt-es-nicht')->on()->mobile()->assertMissing('#site-menu')
        ->click('Menü')->assertVisible('#site-menu')->assertAttribute('[aria-controls="site-menu"]', 'aria-expanded', 'true');
});
it('shows a visible focus ring on the skip link', function () {
    // Tab drücken → @skip-link sichtbar; getComputedStyle(document.activeElement).outlineStyle !== 'none' in hell und dunkel
});
```
- [ ] **Step 2:** `ddev exec ./vendor/bin/pest tests/Feature/Site tests/Unit/View` → FAIL.
- [ ] **Step 3:** Implementieren. `app.css`: `@import` der sechs Fontsource-Gewichte, Tokens als `:root`-Variablen (Tabelle oben, drei Blöcke wie im Entwurf: dunkel Standard, `@media (prefers-color-scheme: light) { :root:not([data-theme="dark"]) }`, `:root[data-theme="light"]`; zusätzlich `:root[data-theme="dark"]` explizit dunkel), `@theme inline` mappt `--color-bg: var(--bg)` usw. sowie `--font-sans: 'Barlow', …`, `--font-display: 'Barlow Condensed', …`, `--breakpoint-nav: 47.5rem`. `app.js`: Theme-Umschalter und Menü-Button (Vanilla JS, kein Alpine). 404: `h1` „Seite nicht gefunden“, Suchformular, Links auf Startseite/Serien/Magazin. 403/419/500/503 analog, 5xx mit `bare`. `PageMeta`, `Excerpt`, `MediaUrls`, Helfer in `tests/Pest.php`, `Paginator::defaultView('pagination.site')`.
- [ ] **Step 4:** Feature/Unit → PASS. `ddev composer test:browser` → PASS. `ddev npm run build && grep -rE "bunny|googleapis" public/build` → keine Treffer.
- [ ] **Step 5: Commit** – `"Grundlayout mit Design-Tokens, lokalen Schriften und Fehlerseiten"`

### Task 3: ContentResolver und Weiterleitungs-Fallback

**Files:**
- Create: `app/Routing/ContentResolver.php`, `app/Routing/RedirectResolver.php`
- Modify: `app/Routing/ContentUrl.php` (Season, Charakterliste, Galerie, Segment→Typ), `app/Models/Redirect.php` (`TARGET_PATTERN`, `isSafeTarget()`), `app/Filament/Resources/Redirects/Schemas/RedirectForm.php` (Regex aus `Redirect::TARGET_PATTERN`), `bootstrap/app.php` (Renderer für `NotFoundHttpException`), `config/stvc.php`
- Test: `tests/Feature/Site/ContentResolverTest.php`, `tests/Feature/Site/RedirectFallbackTest.php`, `tests/Feature/Filament/RedirectFormTest.php` (bzw. bestehende Redirect-Tests ergänzen)

**Interfaces:**
- Produces:
  - `ContentUrl::for()` zusätzlich `Season` → `/serien/{series}/staffel-{n}`; `ContentUrl::seriesCharacters(Series): string` → `/serien/{series}/charaktere`; `ContentUrl::seriesGallery(Series): string` → `/serien/{series}/galerie`; `ContentUrl::typeFromSegment(string $segment): ?ArticleType` (Umkehrung von `articleType()`).
  - `App\Routing\ContentResolver` (Singleton im Container), alle Finder ignorieren den Veröffentlichungsstatus:
    - `series(string $slug): ?Series`, `season(Series $series, int $number): ?Season`, `episode(Series $series, ?int $seasonNumber, string $slug): ?Episode` (`null` = Film ohne Staffel, `season_id IS NULL`), `character(string $slug): ?Character`, `article(ArticleType $type, int $year, string $slug): ?Article`, `archiveSection(string $slug): ?ArchiveSection`, `archivePage(ArchiveSection $section, string $slug): ?ArchivePage`, `author(string $slug): ?Author`
    - `resolve(string $path): ?Model` – Pfad (ohne Query) auf genau die Muster von `ContentUrl` abbilden (Reihenfolge: `/serien/{s}/charaktere/{c}`, `/serien/{s}/staffel-{n}/{e}`, `/serien/{s}/staffel-{n}`, `/serien/{s}/{e}` ausser `charaktere`/`galerie`, `/serien/{s}`, `/magazin/{seg}/{yyyy}/{slug}`, `/archiv/{sec}/{page}`, `/archiv/{sec}`, `/autoren/{a}`); unbekannt → `null`.
    - `isPublic(Model $model): bool` – `Publishable`: Status `published` und `published_at <= now()`; Episode zusätzlich Serie sichtbar; Charakter zusätzlich mind. eine sichtbare Serie; `Series`: `is_visible`; `Season`: Serie sichtbar; `ArchiveSection`: `true`; `Author`: `! is_anonymized && (is_public_profile || hat veröffentlichten Artikel)`.
    - `fallbackFor(Model $model): string` – Episode/Season → Serie (falls öffentlich) sonst `/serien`; Charakter → erste sichtbare Serie sonst `/serien`; Series → `/serien`; Article → `ContentUrl::articleType($type)`; ArchivePage → Bereich; Author → `/team`; sonst `/`.
  - `Redirect::TARGET_PATTERN = '#^(https?://\S+|/(?![/\\\\])\S*)$#i'`, `Redirect::isSafeTarget(string $url): bool`.
  - `App\Routing\RedirectResolver::KNOWN_PARAMS = ['id', 'ressortnummer', 'rubriknummer']`, `LEGACY_EXTENSIONS = ['php', 'stvc', 'htm', 'html', 'shtml']`, `SITE_PREFIXES = ['serien', 'magazin', 'archiv', 'autoren', 'team', 'suche', 'vorschau', 'admin', 'livewire', 'build', 'storage']`; `respond(Request $request): ?RedirectResponse`. Ablauf nur für GET/HEAD, Quelle `$request->getRequestUri()`:
    1. `Redirect::normalizePath()` exakt; 2. Pfad + nur `KNOWN_PARAMS` (sortiert, normalisiert); 3. ist der Pfad nicht kleingeschrieben und passt die kleingeschriebene Fassung auf eine GET-Route → 301 dorthin (Query bleibt); 4. erstes Segment nicht in `SITE_PREFIXES`: Elternpfade (ohne Query, ohne `/` selbst) von hinten kürzen und exakt nachschlagen → Treffer mit **302**; 5. Endung in `LEGACY_EXTENSIONS` → 302 auf `/`; sonst `null` (normales 404).
    - Treffer: Ziel mit `isSafeTarget()` prüfen (sonst `Log::warning` und `null`); relatives Ziel über `ContentResolver::resolve()` – gefundenes, nicht öffentliches Modell → **302** auf `fallbackFor()`; sonst gespeicherter Statuscode. Treffer zählen (`hits + 1`, `last_hit_at`) per Query-Update ohne Model-Events, nur wenn `config('stvc.redirects.count_hits')`.
  - `bootstrap/app.php`: `$exceptions->render(fn (NotFoundHttpException $e, Request $r) => app(RedirectResolver::class)->respond($r))`.

- [ ] **Step 1: Failing Tests** (Ziele sind Pfade; Routen der Seiten gibt es teils noch nicht – geprüft wird nur Status + `Location`)

```php
// RedirectFallbackTest
it('redirects an exact legacy path', function () {
    Redirect::factory()->create(['from_path' => '/artikel/news/news_1035490412.php', 'to_url' => '/magazin/news/2002/x']);
    $this->get('/artikel/news/news_1035490412.php')->assertStatus(301)->assertHeader('Location', url('/magazin/news/2002/x'));
    expect(Redirect::first()->hits)->toBe(1);
});
it('matches path plus known parameters only', function () {
    Redirect::factory()->create(['from_path' => '/ressorts.stvc?ressortnummer=6', 'to_url' => '/serien']);
    $this->get('/RESSORTS.stvc?x=y&ressortnummer=6')->assertRedirect('/serien');
});
it('handles url variants', function () {
    Redirect::factory()->create(['from_path' => '/voyager/episodenguide/der fürsorger.php', 'to_url' => '/serien/voyager']);
    $this->get('/voyager/episodenguide/der%20f%C3%BCrsorger.php')->assertRedirect('/serien/voyager');
    $this->get('/voyager/episodenguide/der%20f%C3%BCrsorger.php/')->assertRedirect('/serien/voyager');
    Redirect::factory()->create(['from_path' => '/serienguide/m%FCnchen.php', 'to_url' => '/serien']);
    $this->get('/serienguide/m%FCnchen.php')->assertRedirect('/serien'); // Latin-1-kodiert wie in Alt-Links
    Redirect::factory()->create(['from_path' => '/voyager', 'to_url' => '/serien/voyager']);
    $this->get('/voyager/unbekannt/irgendwas.php')->assertStatus(302)->assertHeader('Location', url('/serien/voyager'));
    $this->get('/ganz/unbekannt.stvc')->assertStatus(302)->assertHeader('Location', url('/'));
    $this->get('/serien/gibt-es-nicht')->assertNotFound();
    $this->get('/gibt-es-nicht')->assertNotFound();
});
it('lowercases new urls', function () {
    Route::get('/testseite/unterseite', fn () => 'ok'); // Seitenrouten entstehen erst ab Task 4
    $this->get('/Testseite/Unterseite?x=1')->assertStatus(301)->assertHeader('Location', url('/testseite/unterseite?x=1'));
});
it('sends redirects to unpublished content to the overview', function () {
    $article = Article::factory()->draft()->create(['type' => ArticleType::News]);
    Redirect::factory()->create(['from_path' => '/alt.php', 'to_url' => ContentUrl::for($article)]);
    $this->get('/alt.php')->assertStatus(302)->assertHeader('Location', url('/magazin/news'));
});
it('refuses unsafe targets', function () {
    Redirect::factory()->create(['from_path' => '/boese.php', 'to_url' => '/\\evil.example']);
    $this->get('/boese.php')->assertNotFound();
});
it('does not count hits when disabled', function () { /* config(['stvc.redirects.count_hits' => false]) → hits bleibt 0 */ });
it('ignores non-GET requests', function () { /* post('/alt.php') → 405/404, keine Weiterleitung */ });
```

```php
// ContentResolverTest
it('resolves every ContentUrl pattern back to its model', function () {
    // Serie, Staffel, Episode mit Staffel, Film ohne Staffel, Charakter, Artikel je Typ, Archivbereich, Archivseite, Autor:
    // expect($resolver->resolve(ContentUrl::for($m))?->is($m))->toBeTrue() für alle
});
it('decides publicity', function () {
    // Entwurf/geplant/künftiges published_at → false; Episode in unsichtbarer Serie → false; anonymisierter Autor → false;
    // Autor ohne Profil mit veröffentlichtem Artikel → true, ohne Artikel → false
});
it('finds fallbacks', function () { /* je Modelltyp die Tabelle aus Interfaces */ });
```
- Zielprüfung im Formular: `'/\\evil.example'` und `'//evil.example'` → Validierungsfehler; `'/serien'`, `'https://alt.stvc.de/forum'` → gültig.
- [ ] **Step 2:** `ddev exec ./vendor/bin/pest tests/Feature/Site/ContentResolverTest.php tests/Feature/Site/RedirectFallbackTest.php` → FAIL.
- [ ] **Step 3:** Implementieren gemäss Interfaces.
- [ ] **Step 4:** Tests → PASS; bestehende Redirect-/Import-Tests grün (`ddev composer test`).
- [ ] **Step 5: Commit** – `"Weiterleitungen alter Adressen als Fallback vor dem 404"`

### Task 4: Modell „Seite“, Filament-Ressource und Intern-Seiten

**Files:**
- Create: `database/migrations/2026_12_02_100000_create_pages_table.php`, `app/Models/Page.php`, `database/factories/PageFactory.php`, `app/Policies/PagePolicy.php`, `app/Filament/Resources/Pages/PageResource.php`, `…/Pages/Pages/{ListPages,CreatePage,EditPage}.php`, `…/Pages/Schemas/PageForm.php`, `…/Pages/Tables/PagesTable.php`, `app/Http/Controllers/Site/PageController.php`, `resources/views/site/page.blade.php`
- Modify: `database/seeders/StructureSeeder.php`, `app/Routing/ContentUrl.php`, `app/Routing/ContentResolver.php`, `routes/web.php`, `resources/views/components/site/footer.blade.php`
- Test: `tests/Feature/Site/PageTest.php`, `tests/Feature/Filament/PageResourceTest.php`, `tests/Browser/PageTest.php`

**Interfaces:**
- Consumes: Layout, `PageMeta`, `x-rich-text` (Task 2); `ContentResolver` (Task 3).
- Produces:
  - Tabelle `pages`: `id`, `title` (string 255), `slug` (string 100, unique), `body` (longText, nullable), `is_published` (bool, default false), `show_in_footer` (bool, default false), `sort` (unsigned smallint, default 0), `timestamps`.
  - `App\Models\Page` (`HasFactory`, `HasScopedSlug` global): fillable `title, slug, body, is_published, show_in_footer, sort`; Casts `body` → `SanitizedHtml`, Bools; `RESERVED_SLUGS = ['serien', 'magazin', 'archiv', 'autoren', 'team', 'suche', 'vorschau', 'admin', 'livewire', 'build', 'storage', 'sitemap', 'up']`; Scopes `published()` (`is_published = true`), `footer()` (`published()->where('show_in_footer', true)->orderBy('sort')->orderBy('id')`). Factory-States `published()`, `inFooter()`.
  - `ContentUrl::for(Page)` → `/{slug}`; `ContentResolver::page(string $slug): ?Page`, `resolve()` erkennt `/{slug}` (ein Segment, `[a-z0-9-]+`), `isPublic(Page)` = `is_published`, `fallbackFor(Page)` = `/`.
  - Route `pages.show` (zuletzt registriert); Footer-Bereich `<nav aria-label="Intern">` mit `Page::footer()` und dem Link „Team“ (`ContentUrl::overview('team')`).
  - `PagePolicy`: alle Fähigkeiten nur `$user->isEditor()`. Ressource: Navigationsgruppe „Intern“, Label „Seite“/„Seiten“; Formular: Titel, Slug (Regex `^[a-z0-9-]+$`, unique, `not_in:` `RESERVED_SLUGS`), Rich-Text-Editor wie bei Archivseiten, Toggles „Veröffentlicht“, „Im Footer anzeigen“, Sortierung.
  - `StructureSeeder` (idempotent, `firstOrCreate` per Slug, nie überschreiben): `impressum` „Impressum“, `datenschutz` „Datenschutz“, `kontakt` „Kontakt“ (alle `show_in_footer = true`, Sortierung 0–2) und `community` „Die Community kehrt zurück“ (`show_in_footer = false`); alle unveröffentlicht, `body = null`.
  - Seite `community` dient zusätzlich als Text des Community-Kastens auf der Startseite (Task 5).

- [ ] **Step 1: Failing Tests**

```php
// PageTest
it('shows a published page', function () {
    Page::factory()->published()->create(['slug' => 'impressum', 'title' => 'Impressum', 'body' => '<p>Verantwortlich</p>']);
    $this->get('/impressum')->assertOk()->assertSee('<h1', false)->assertSee('Verantwortlich');
});
it('hides unpublished pages', function () {
    Page::factory()->create(['slug' => 'datenschutz']);
    $this->get('/datenschutz')->assertNotFound();
});
it('escapes the title', function () {
    Page::factory()->published()->create(['slug' => 'x', 'title' => xss()]);
    assertEscaped($this->get('/x'));
});
it('lists footer pages', function () { /* veröffentlichte footer-Seite im Footer, unveröffentlichte nicht, 'community' nicht */ });
it('does not shadow other routes', function () {
    $this->get('/admin/login')->assertOk();
    $this->get('/up')->assertOk();
});
it('seeds empty drafts once', function () {
    $this->seed(StructureSeeder::class); $this->seed(StructureSeeder::class);
    expect(Page::count())->toBe(4)->and(Page::published()->count())->toBe(0);
});
```
```php
// PageResourceTest
it('allows only editors', function () { /* redakteur → 403 auf Liste; chefredaktion → 200 */ });
it('rejects reserved and malformed slugs', function () { /* 'serien', 'Impressum', 'a/b' → Fehler bei slug */ });
it('sanitizes the body', function () { /* <script> wird entfernt */ });
```
```php
// tests/Browser/PageTest.php
it('is accessible', function () {
    Page::factory()->published()->create(['slug' => 'kontakt', 'title' => 'Kontakt', 'body' => '<p>Schreib uns.</p>']);
    assertAccessible('/kontakt');
});
```
- [ ] **Step 2:** Tests → FAIL.
- [ ] **Step 3:** Implementieren; Kontakt bleibt reiner Text (kein Formular).
- [ ] **Step 4:** Tests → PASS; `ddev composer test`.
- [ ] **Step 5: Commit** – `"Pflegbare Seiten für Impressum, Datenschutz, Kontakt und Community"`

### Task 5: Startseite

**Files:**
- Create: `app/Http/Controllers/Site/HomeController.php`, `resources/views/site/home.blade.php`, `resources/views/components/article/card.blade.php`
- Modify: `routes/web.php` (`welcome` ersetzen), `config/stvc.php` (`legacy_site_url`), `.env.example` (`STVC_LEGACY_SITE_URL=`)
- Delete: `resources/views/welcome.blade.php`
- Test: `tests/Feature/Site/HomeTest.php`, `tests/Browser/HomeTest.php`

**Interfaces:**
- Consumes: Layout, `x-media.cover`, `Excerpt`, `MediaUrls` (Task 2); `Page` (Task 4).
- Produces:
  - `<x-article.card :article="Article" :heading-level="3" :show-lead="true">` – Bild (`x-media.cover` mit Label = Typ-Label bzw. erste Serie), Kicker (Typ-Label), Titel als Link, `<time>`, Einleitung per `Excerpt::from($article->lead ?? $article->body, 140)`. Erwartet geladene `media`.
  - View-Daten `site.home`: `lead` (?Article – neuester veröffentlichter Artikel mit Titelbild, sonst neuester überhaupt), `news` (6 neueste News ohne `lead`), `latestReview`, `latestFocus` (?Article), `universes` (Universen nach `sort` mit sichtbaren Serien `sort, title`), `archiveSections` (mit `pages_count` veröffentlichter Seiten), `community` (?Page `community`, nur veröffentlicht), `legacyUrl` (`config('stvc.legacy_site_url')`).
  - `PageMeta`: Titel `config('stvc.site.name')`, Beschreibung `config('stvc.site.description')`.

- [ ] **Step 1: Failing Tests** (`HomeTest`)
  - `it('shows the newest published article with image as lead')` – Artikel A (neuer, ohne Bild), B (älter, mit Bild) → B im Aufmacher (`data-test="lead"`), A in der News-Liste.
  - `it('never shows unpublished articles')` – Entwurf, `inReview`, geplant (`status published`, `published_at` morgen) nicht sichtbar.
  - `it('shows series tiles per universe')` – unsichtbare Serie fehlt; Links = `ContentUrl::for($series)`.
  - `it('shows the community box only when its page is published')` – Text aus `Page community`; Link auf `legacy_site_url` nur, wenn gesetzt.
  - `it('has no tv guide, poll or donation box')` – `assertDontSee('TV Guide')`, `assertDontSee('Umfrage')`, `assertDontSee('unterstützen')`.
  - `it('escapes plain text')` – Artikel mit `title`/`lead` = `xss()` → `assertEscaped`.
  - `it('renders an empty state without content')` – leere DB → 200, Hinweis „Noch keine Artikel veröffentlicht.“
  - `it('does not run n+1 queries')` – `assertQueryCountStable('/', fn () => Article::factory()->published()->count(10)->create())`.
  - Browser: `assertAccessible('/')` mit je einem Artikel pro Typ, einer Serie je Universum, veröffentlichter Community-Seite.
- [ ] **Step 2:** Tests → FAIL.
- [ ] **Step 3:** Implementieren (Layout nach Entwurf: Aufmacher gross, darunter News-Raster, Seitenleiste mit Rezension/Focus und Community-Kasten, darunter Serien-Kacheln je Universum und Archiv-Teaser).
- [ ] **Step 4:** Tests → PASS.
- [ ] **Step 5: Commit** – `"Startseite"`

### Task 6: Serienübersicht, Serienseite und Galerie

**Files:**
- Create: `app/Http/Controllers/Site/{SeriesIndexController,SeriesController,SeriesGalleryController}.php`, `resources/views/site/series/{index,show,gallery}.blade.php`
- Modify: `routes/web.php`
- Test: `tests/Feature/Site/SeriesTest.php`, `tests/Browser/SeriesTest.php`

**Interfaces:**
- Consumes: `ContentResolver::series()`, `isPublic()`, `ContentUrl::for(Season)`, `seriesCharacters()`, `seriesGallery()` (Task 3); Layout-Bausteine (Task 2); `x-article.card` (Task 5).
- Produces:
  - `/serien`: Universen (`sort`, `id`) mit sichtbaren Serien (`sort`, `title`), Karte mit Cover/Platzhalter, Titel, Kürzel, Laufzeit (`year_start`–`year_end`, offen = „seit …“), Typ-Label, Anzahl veröffentlichter Episoden (`withCount` mit `published`-Constraint).
  - `/serien/{series}`: Beschreibung (`x-rich-text`), Fakten-`dl`, Staffelliste (Nummer, Titel, Anzahl veröffentlichter Episoden, Link `ContentUrl::for($season)`); bei Filmreihe/Episoden ohne Staffel direkt die Liste der veröffentlichten Filme (`x-episode.row` aus Task 7 – bis dahin einfache Liste, Task 7 tauscht aus); bis 8 Charaktere mit Link auf Liste; die 12 ersten Galeriebilder mit Link „Alle Bilder“; bis 5 neueste veröffentlichte Artikel mit Serienbezug.
  - `/serien/{series}/galerie`: Galerie paginiert (`config('stvc.per_page.gallery')`), `figure` + `figcaption` (Caption escaped), Bild verlinkt aufs Original (`getUrl()`); Seite ausserhalb → 404.
  - Brotkrumen: Startseite › Serien › {Serie} (› Galerie).

- [ ] **Step 1: Failing Tests** (`SeriesTest`)
  - `it('lists visible series grouped by universe')` – Reihenfolge nach `sort`, bei gleichem `sort` nach Titel; unsichtbare fehlt.
  - `it('shows a series with its seasons and published episode counts')` – Staffel 1 mit 2 veröffentlichten + 1 Entwurf → „2 Episoden“.
  - `it('lists films without seasons directly')`.
  - `it('returns 404 for hidden or unknown series')`.
  - `it('escapes plain text')` – `title`, `short_title`, Galerie-Caption mit `xss()`.
  - `it('shows an empty state for a series without episodes')`.
  - `it('paginates the gallery and 404s beyond the last page')` – 49 Bilder (`Storage::fake`) → Seite 2 hat 1 Bild, `?page=3` → 404.
  - `it('does not run n+1 queries')` – für `/serien` (weitere Serien) und `/serien/{s}` (weitere Staffeln, Charaktere, Artikel).
  - Browser: `assertAccessible('/serien')`, `assertAccessible(ContentUrl::for($series))`, `assertAccessible(ContentUrl::seriesGallery($series))`.
- [ ] **Step 2:** Tests → FAIL.
- [ ] **Step 3:** Implementieren.
- [ ] **Step 4:** Tests → PASS.
- [ ] **Step 5: Commit** – `"Serienübersicht, Serienseite und Galerie"`

### Task 7: Episodenguide (Staffel) und Episode

**Files:**
- Create: `app/Http/Controllers/Site/{SeasonController,EpisodeController}.php`, `resources/views/site/series/season.blade.php`, `resources/views/site/episodes/show.blade.php`, `resources/views/components/episode/row.blade.php`, `resources/views/components/rating.blade.php`
- Modify: `routes/web.php`, `resources/views/site/series/show.blade.php` (Filmliste mit `x-episode.row`)
- Test: `tests/Feature/Site/EpisodeGuideTest.php`, `tests/Browser/EpisodeGuideTest.php`

**Interfaces:**
- Consumes: `ContentResolver::season()/episode()` (Task 3).
- Produces:
  - `<x-rating :value="?float" :max="10">` – „7,5 von 10“ als Text (`aria-label` gleichlautend) plus dekorative Balken (`aria-hidden`); `null` → nichts.
  - `<x-episode.row :episode>` – Nummer („S1 · E3“ bzw. laufende Nummer bei Filmen), Titel-Link, Originaltitel, Erstausstrahlung DE, `x-rating`. Erwartet geladene `series`, `season`.
  - `/serien/{s}/staffel-{n}`: Staffel-Reiter (`<nav aria-label="Staffeln">`, aktive `aria-current="page"`), Episodenliste veröffentlichter Episoden nach `number_in_season`, `id`; Seitenleiste „Zur Serie“ (`dl`: Staffeln, Originalausstrahlung USA/Deutschland aus erster/letzter Episode). Unbekannte Staffel → 404; Staffel ohne veröffentlichte Episoden → Leerzustand.
  - Episode: `h1` Titel, Originaltitel, „Staffel n, Episode m“, Kurzinhalt (`nl2br(e())`), Inhalt/Kritik/Fazit (`x-rich-text` mit Zwischenüberschriften „Inhalt“, „Kritik“, „Fazit“, nur wenn gefüllt), Wertung (`x-rating`), Kasten „Episodendaten“ (`dl`: Regie, Story, Drehbuch, Gaststars – `nl2br(e())`), Kasten „Erstausstrahlung“ (DE/US) mit Quoten-Tabelle je Markt (`<table>` mit `<caption>`, `<th scope>`; nur befüllte Spalten), Galerie, Navigation „Vorherige/Nächste Episode“ (nur veröffentlichte, innerhalb der Serie nach Staffel, `number_in_season`, `id`). Film-URL `/serien/{s}/{e}` nur für Episoden ohne Staffel; Episode mit Staffel über Film-URL → 404.

- [ ] **Step 1: Failing Tests** (`EpisodeGuideTest`)
  - `it('lists published episodes of a season in order')` – Entwurf fehlt; Reihenfolge 1, 2, 3.
  - `it('marks the current season tab')`.
  - `it('shows an episode with credits, rating and viewerships')` – Quoten DE/US sichtbar, Wertung „7,5 von 10“.
  - `it('shows a film without season')` und `it('404s a seasoned episode under the film url')`.
  - `it('404s unpublished, future and hidden-series episodes')`.
  - `it('escapes plain text')` – `title`, `original_title`, `synopsis`, `guest_stars`, `director` mit `xss()`; Zeilenumbruch in `guest_stars` → `<br />`.
  - `it('never shows comments')` – sichtbarer und importierter Kommentar zur Episode → Text beider fehlt.
  - `it('links previous and next published episodes')`.
  - `it('shows an empty state for a season without published episodes')`.
  - `it('does not run n+1 queries')` – Staffelseite mit weiteren Episoden (inkl. Cover).
  - Browser: `assertAccessible()` für Staffelseite und Episode (mit Quoten und Wertung).
- [ ] **Step 2:** Tests → FAIL.
- [ ] **Step 3:** Implementieren.
- [ ] **Step 4:** Tests → PASS.
- [ ] **Step 5: Commit** – `"Episodenguide und Episodenseite"`

### Task 8: Charaktere

**Files:**
- Create: `app/Http/Controllers/Site/{CharacterIndexController,CharacterController}.php`, `resources/views/site/characters/{index,show}.blade.php`
- Modify: `routes/web.php`
- Test: `tests/Feature/Site/CharacterTest.php`, `tests/Browser/CharacterTest.php`

**Interfaces:**
- Consumes: `ContentResolver::series()/character()` (Task 3).
- Produces:
  - `/serien/{s}/charaktere`: veröffentlichte Charaktere der Serie, `orderBy('characters.sort')->orderBy('characters.name')->orderBy('characters.id')`, Karte mit Cover/Platzhalter, Name, Darsteller, Rang.
  - `/serien/{s}/charaktere/{c}`: Charakter muss zur Serie gehören (sonst 404); ist `{s}` nicht die erste sichtbare Serie (Sortierung wie `ContentUrl`), **301** auf `ContentUrl::for($character)`. Inhalt: Name (`h1`), Darsteller, Rang, Kurzbeschreibung (`nl2br(e())`), Daten-`dl` (Geburtsdatum-Text, Geburtsort, Darsteller-Geburtsdatum/-ort), Biografie Charakter/Darsteller (`x-rich-text`), Galerie, Serienliste.

- [ ] **Step 1: Failing Tests**
  - `it('lists published characters in sort order')`, `it('404s unpublished characters and foreign series')`, `it('redirects to the canonical series')`, `it('escapes plain text')` (`name`, `actor_name`, `rank`, `summary`, `birth_place`), `it('shows an empty state')`, `it('does not run n+1 queries')`.
  - Browser: `assertAccessible()` für Liste und Charakter.
- [ ] **Step 2:** Tests → FAIL.
- [ ] **Step 3:** Implementieren.
- [ ] **Step 4:** Tests → PASS.
- [ ] **Step 5: Commit** – `"Charakterseiten"`

### Task 9: Magazin-Übersicht mit Livewire-Filtern

**Files:**
- Create: `app/Livewire/MagazineList.php`, `resources/views/livewire/magazine-list.blade.php`, `app/Http/Controllers/Site/MagazineController.php`, `resources/views/site/magazine/index.blade.php`
- Modify: `routes/web.php`, `database/factories/TagFactory.php` (falls States nötig)
- Test: `tests/Feature/Site/MagazineListTest.php`, `tests/Browser/MagazineTest.php`

**Interfaces:**
- Consumes: `x-article.card` (Task 5), `ContentUrl::typeFromSegment()` (Task 3).
- Produces:
  - `App\Livewire\MagazineList` (`<livewire:magazine-list :locked-type="?string">`, `use WithPagination`): `#[Url(as: 'typ')] public ?string $type` (Segmentwert `news|kolumnen|rezensionen|specials`), `#[Url(as: 'serie')] public ?string $series` (Serien-Slug), `#[Url(as: 'tag')] public ?string $tag` (Tag-Slug), `public ?string $lockedType` (bei `/magazin/{type}` gesetzt, Typ-Filter dann ausgeblendet). Unbekannte Werte werden ignoriert (kein Fehler). Filteränderung setzt Seite 1 zurück. Abfrage: `Article::published()->with('media')`, Sortierung `published_at desc, id desc`, `paginate(config('stvc.per_page.magazine'))->onEachSide(1)`. Optionen: Typen aus `ArticleType`, Serien = sichtbare Serien mit veröffentlichten Artikeln, Tags = Tags mit veröffentlichten Artikeln (nach Name).
  - Filterformular `<form method="get">` mit beschrifteten `<select>` (`wire:model.live`) und Schaltfläche „Filtern“ (ohne JS nutzbar); Ergebnisanzahl in `aria-live="polite"`.
  - `?page` ungültig (`abc`, `0`, `-1`) → Seite 1; grösser als letzte Seite → Leerzustand mit Link „Zur ersten Seite“ (Livewire) – **Controller-Listen** (Galerie, Autoren, Archiv) antworten stattdessen 404.
  - `/magazin` Titel „Magazin“, `/magazin/{type}` Titel = Plural-Label (`News`, `Kolumnen`, `Rezensionen`, `Specials`); unbekannter Typ → 404 (Routen-Constraint).

- [ ] **Step 1: Failing Tests** (`MagazineListTest`, mit `livewire()` und HTTP)
  - `it('lists published articles newest first')` – Entwurf/geplant fehlen; Gleichstand `published_at` → höhere `id` zuerst.
  - `it('filters by type, series and tag')` – je Filter `->set('series', 'voyager')` → nur passende; URL-Parameter `?typ=rezensionen&serie=voyager` beim Erstaufruf wirksam (HTTP-Test).
  - `it('ignores unknown filter values')` – `?typ=quatsch&serie=gibtsnicht` → 200, alle Artikel.
  - `it('locks the type on a type page')` – `/magazin/kolumnen` zeigt nur Focus, kein Typ-Select.
  - `it('handles pagination edges')` – 25 Artikel: Seite 2 hat 1; `?page=abc` → Seite 1; `?page=99999` → 200 mit Leerzustand; Paginierung zeigt höchstens 1 Nachbarseite je Seite plus erste/letzte.
  - `it('shows an empty state for filters without results')`.
  - `it('escapes plain text')`, `it('does not run n+1 queries')` (`/magazin` mit 10 weiteren Artikeln inkl. Cover und Tags).
  - Browser: `assertAccessible('/magazin')`; Filter per Select wählen → Liste aktualisiert ohne Reload, URL enthält `typ=`.
- [ ] **Step 2:** Tests → FAIL.
- [ ] **Step 3:** Implementieren.
- [ ] **Step 4:** Tests → PASS.
- [ ] **Step 5: Commit** – `"Magazin-Übersicht mit Filtern nach Typ, Serie und Tag"`

### Task 10: Artikelseite (News, Kolumnen, Rezensionen, Specials)

**Files:**
- Create: `app/Http/Controllers/Site/ArticleController.php`, `resources/views/site/magazine/article.blade.php`, `resources/views/components/review/box.blade.php`, `app/View/ReviewFacts.php`
- Modify: `routes/web.php`, `database/factories/ReviewSubjectFactory.php` (States `book()`, `film()`, `game()`), `database/factories/AuthorFactory.php` (States `publicProfile()`, `anonymized()`)
- Test: `tests/Feature/Site/ArticleTest.php`, `tests/Unit/View/ReviewFactsTest.php`, `tests/Browser/ArticleTest.php`

**Interfaces:**
- Consumes: `ContentResolver::article()` (Task 3), `x-rating` (Task 7).
- Produces:
  - `App\View\ReviewFacts`: `details(ReviewSubject $s): list<array{label: string, value: string, url: string|null}>` – Labels: `isbn` ISBN, `publisher` Verlag (Buch) bzw. Publisher (Spiel), `pages` Seiten, `price` Preis (`Number::currency(…, 'EUR', 'de')`), `volume` Band, `year` Jahr, `country` Land, `runtime` Laufzeit („n Min.“), `director` Regie, `cast` Darsteller, `original_title` Originaltitel, `developer` Entwickler, `genre` Genre, `release` Erscheinungstermin (Datum deutsch), `website` Website (`url` nur bei `http(s)`), `min_hardware` Mindestanforderungen, `recommended_hardware` Empfohlene Hardware; unbekannte Schlüssel → `Str::ucfirst`. `scores(ReviewSubject $s): list<array{label: string, value: string, max: int|null}>` – Labels `action` Action, `spannung` Spannung, `humor` Humor, `erotik` Erotik, `anspruch` Anspruch, `grafik` Grafik, `sound` Sound, `bedienung` Bedienung, `spieltiefe` Spieltiefe, `multiplayer` Mehrspieler; `max` = `config('stvc.review_scales.{type}')`, nur wenn der Wert eine ganze Zahl in `0..max` ist, sonst `null` (Wert wird als Text gezeigt).
  - `<x-review.box :subject>` – Typ-Label + Titel, Detail-`dl`, Teilwertungen („3 von 5“ bzw. Rohtext), Gesamtnote `x-rating :max="10"`.
  - Artikelseite: Kicker, `h1`, Einleitung (`nl2br(e())`), Titelbild `hero` (eager) bzw. Platzhalter, Autorenzeile (`display_name`; Link auf `ContentUrl::for($author)` nur bei `isPublic`), Datum, Body (`x-rich-text`), Quelle (Name; Link nur `http(s)`), bei Rezension `x-review.box`, Serien- und Tag-Links (Tag → `/magazin?tag={slug}`), Artikelserie mit Teileliste (nur veröffentlichte Teile, aktueller markiert), Seitenleiste „Aktuelle News“ (5). Typ-Segment und Jahr müssen exakt passen, sonst 404. `views` wird nicht hochgezählt.
  - Der View `site.magazine.article` nimmt zusätzlich `bool $preview = false` (Task 14).

- [ ] **Step 1: Failing Tests**
  - `it('shows a news article')`, `it('404s wrong type segment or year')`, `it('404s drafts, scheduled and archived articles')`.
  - `it('shows a review with scale')` – Film-Scores `['action' => 4, 'humor' => 'gut']` → „4 von 5“, „gut“; Gesamtnote 8.0 → „8 von 10“.
  - `it('links only public authors')` – anonymisierter Autor: „Ehemaliges Redaktionsmitglied“ ohne Link und ohne echten Namen im HTML.
  - `it('renders the source link only for http urls')` – `source_url = 'javascript:alert(1)'` → kein `href="javascript`.
  - `it('escapes plain text')` – `kicker`, `title`, `lead`, `source_name`, Review-`title`, Detailwerte mit `xss()`; `title` mit `&` erscheint als `&amp;` genau einmal (nicht `&amp;amp;`).
  - `it('never shows comments')`.
  - `it('lists published parts of an article series')`.
  - `ReviewFactsTest`: Labels, Skalen, unbekannte Schlüssel, `website` ohne http → `url` null.
  - Browser: `assertAccessible()` für News ohne Bild und Rezension mit Wertungen; **lange Titel**: Titel `'Föderationsraumschiffsklassifikationsverzeichnisaktualisierung & „Anführungszeichen“'` auf `->on()->mobile()` → `script('document.documentElement.scrollWidth <= window.innerWidth')` ist `true`.
- [ ] **Step 2:** Tests → FAIL.
- [ ] **Step 3:** Implementieren.
- [ ] **Step 4:** Tests → PASS.
- [ ] **Step 5: Commit** – `"Artikelseite mit Rezensionswertungen"`

### Task 11: Archiv

**Files:**
- Create: `app/Http/Controllers/Site/{ArchiveIndexController,ArchiveSectionController,ArchivePageController}.php`, `resources/views/site/archive/{index,section,page}.blade.php`
- Modify: `routes/web.php`
- Test: `tests/Feature/Site/ArchiveTest.php`, `tests/Browser/ArchiveTest.php`

**Interfaces:**
- Consumes: `ContentResolver::archiveSection()/archivePage()` (Task 3).
- Produces:
  - `/archiv`: Bereiche (`sort`, `id`) mit Beschreibung (`nl2br(e())`) und Anzahl veröffentlichter Seiten.
  - `/archiv/{section}`: veröffentlichte Seiten (`sort`, `title`, `id`), paginiert `config('stvc.per_page.archive')`; Seite ausserhalb → 404; leer → Leerzustand.
  - `/archiv/{section}/{page}`: Titel, Body (`x-rich-text`), Galerie, Anhänge (`attachments`: Dateiname escaped, Dateityp, Grösse `Number::fileSize`, Link aufs Original, `download`-Attribut).

- [ ] **Step 1: Failing Tests** – `it('lists sections with published page counts')`, `it('paginates a section and 404s beyond the last page')`, `it('shows a page with attachments')` (PDF per `UploadedFile::fake()->create('rueckblick.pdf', 120, 'application/pdf')`), `it('404s unpublished pages and pages of another section')`, `it('escapes plain text')` (Bereichs-`title`/`description`, Seiten-`title`, Anhang-Dateiname), `it('shows an empty state')`, `it('does not run n+1 queries')`; Browser: `assertAccessible()` für alle drei.
- [ ] **Step 2:** Tests → FAIL.
- [ ] **Step 3:** Implementieren.
- [ ] **Step 4:** Tests → PASS.
- [ ] **Step 5: Commit** – `"Archivseiten"`

### Task 12: Autorenseiten und Team

**Files:**
- Create: `app/Http/Controllers/Site/{AuthorController,TeamController}.php`, `resources/views/site/authors/show.blade.php`, `resources/views/site/team.blade.php`
- Modify: `routes/web.php` (`/autoren` → 301 `/team`)
- Test: `tests/Feature/Site/AuthorTest.php`, `tests/Browser/AuthorTest.php`

**Interfaces:**
- Consumes: `ContentResolver::author()/isPublic()` (Task 3), `x-article.card` (Task 5), Factory-States `publicProfile()`, `anonymized()` (Task 10).
- Produces:
  - `/autoren/{author}`: Name; Bio (`x-rich-text`) und Bild **nur** bei `is_public_profile`; veröffentlichte Artikel (`published_at desc, id desc`) paginiert `config('stvc.per_page.author')`; Seite ausserhalb → 404, `?page=abc` → Seite 1.
  - `/team`: Autoren mit `is_public_profile = true` und `is_anonymized = false`, nach Name; Bild, Name, Bio-Auszug (`Excerpt`), Link auf Autorenseite; leer → Leerzustand.

- [ ] **Step 1: Failing Tests** – `it('shows name and articles of a legacy author without bio')` (Bio gesetzt, aber `is_public_profile = false` → Bio fehlt), `it('shows bio and image for public profiles')`, `it('404s anonymized authors and authors without articles or profile')`, `it('lists only public authors in the team')`, `it('redirects /autoren to /team')`, `it('handles pagination edges')` (21 Artikel; `?page=3` → 404; `?page=abc` → 200), `it('escapes plain text')` (`name`), `it('shows an empty team state')`, `it('does not run n+1 queries')` (Autorenseite, Team); Browser: `assertAccessible()` für Autor und Team.
- [ ] **Step 2:** Tests → FAIL.
- [ ] **Step 3:** Implementieren.
- [ ] **Step 4:** Tests → PASS.
- [ ] **Step 5: Commit** – `"Autorenseiten und Teamseite"`

### Task 13: Suche

**Files:**
- Create: `app/Search/GroupedSearch.php`, `app/Livewire/SiteSearch.php`, `resources/views/livewire/site-search.blade.php`, `app/Http/Controllers/Site/SearchController.php`, `resources/views/site/search.blade.php`
- Modify: `routes/web.php`, `README.md` (Abschnitt „Suche“: Index-Einstellungen nach Deploy synchronisieren, falls nicht vorhanden)
- Test: `tests/Feature/Site/SearchTest.php`, `tests/Browser/SearchTest.php`

**Interfaces:**
- Consumes: `PublishedSearchable` (besteht; Collection-Treiber in Tests), `ContentResolver::isPublic()`.
- Produces:
  - `App\Search\GroupedSearch::search(string $term, ?int $perType = null): array` → `array{episode: Collection<int, Episode>, article: Collection<int, Article>, character: Collection<int, Character>, archive: Collection<int, ArchivePage>}` in genau dieser Reihenfolge; je Modell `Model::search($term)->query(fn ($q) => $q->published()->with(…))->take($perType ?? config('stvc.search.per_type'))->get()`, danach `filter(isPublic)`. Eager Loads: Episode `series, season, media`; Article `media`; Character `series, media`; ArchivePage `section`. Begriff getrimmt; kürzer als `config('stvc.search.min_length')` → alle Gruppen leer.
  - `App\Livewire\SiteSearch` (`<livewire:site-search>`): `#[Url(as: 'q')] public string $q = ''`, Eingabe `wire:model.live.debounce.300ms`, Ergebnisse gruppiert mit Überschriften „Episoden“, „Magazin“, „Charaktere“, „Archiv“ und Anzahl; je Treffer Titel-Link (`ContentUrl::for`), Kontext (Serie bzw. Typ/Datum bzw. Bereich) und Auszug (`Excerpt`). Ergebnisbereich `aria-live="polite"`. Formular funktioniert ohne JS (GET `/suche?q=`).
  - `/suche`: `PageMeta` mit `index: false`.

- [ ] **Step 1: Failing Tests**
  - `it('finds published content grouped by type')` – je Typ ein Treffer „Borg“; Gruppenreihenfolge im HTML: Episoden, Magazin, Charaktere, Archiv.
  - `it('never finds unpublished content')` – Entwurf und künftiges `published_at` mit „Borg“ fehlen; Episode einer unsichtbaren Serie fehlt.
  - `it('ignores too short terms')` – `?q=a` → keine Gruppen, Hinweis „Bitte mindestens 2 Zeichen eingeben.“
  - `it('shows an empty state without results')`.
  - `it('reads the term from the url')` – `get('/suche?q=Borg')` zeigt Treffer serverseitig.
  - `it('escapes the term and results')` – `?q=` + `xss()` → escaped, Treffer-Titel escaped.
  - `it('is not indexed')` – `<meta name="robots" content="noindex">`.
  - `it('does not run n+1 queries')`.
  - Browser: `assertAccessible('/suche?q=Borg')`; Tippen ins Feld zeigt Treffer ohne Reload; Header-Suchformular führt auf `/suche?q=…`.
- [ ] **Step 2:** Tests → FAIL.
- [ ] **Step 3:** Implementieren.
- [ ] **Step 4:** Tests → PASS.
- [ ] **Step 5: Commit** – `"Suche über Episoden, Magazin, Charaktere und Archiv"`

### Task 14: Vorschau im echten Layout

**Files:**
- Modify: `app/Http/Controllers/Preview/ArticlePreviewController.php`, `resources/views/site/magazine/article.blade.php`, `resources/views/components/layouts/site.blade.php` (Slot/Prop für `referrer`)
- Delete: `resources/views/preview/article.blade.php`
- Test: `tests/Feature/Filament/ArticleResourceTest.php` (bestehende Vorschau-Tests bleiben), `tests/Feature/Site/ArticlePreviewTest.php`, `tests/Browser/ArticlePreviewTest.php`

**Interfaces:**
- Consumes: Artikel-View (Task 10).
- Produces: Vorschau rendert `site.magazine.article` mit `preview: true` für jeden Status: `PageMeta(index: false)`, `<meta name="referrer" content="no-referrer">`, Banner „Vorschau – Status: {label}“ (`role="status"`) oberhalb des Artikels; Antwort-Header `X-Robots-Tag: noindex, nofollow`, `Cache-Control: no-store, private`, `Referrer-Policy: no-referrer`.

- [ ] **Step 1: Failing Tests** (`ArticlePreviewTest`) – `it('renders a draft in the site layout')` (Hauptnavigation vorhanden, Banner mit „Entwurf“), `it('is noindex and no-referrer')` (Meta + Header), `it('still requires a valid signature')` (bestehender Test), `it('escapes plain text in preview')`, `it('shows a review box in preview')`; Browser: `assertAccessible()` auf signierter Vorschau-URL.
- [ ] **Step 2:** Tests → FAIL.
- [ ] **Step 3:** Implementieren.
- [ ] **Step 4:** Tests → PASS (`ddev exec ./vendor/bin/pest tests/Feature/Filament/ArticleResourceTest.php tests/Feature/Site/ArticlePreviewTest.php`).
- [ ] **Step 5: Commit** – `"Artikelvorschau im echten Layout"`

### Task 15: SEO – Meta, Canonical, Open Graph, strukturierte Daten, Sitemap

**Files:**
- Create: `app/Seo/StructuredData.php`, `app/Http/Controllers/Site/SitemapController.php`, `resources/views/site/sitemap.blade.php`
- Modify: `resources/views/components/layouts/site.blade.php`, Controller aus Tasks 5–12 (Beschreibung, Bild, `ogType`, JSON-LD), `routes/web.php` (Routen `sitemap`, `robots` vor `pages.show`)
- Delete: `public/robots.txt` (ersetzt durch Route `robots`)
- Test: `tests/Feature/Site/SeoTest.php`, `tests/Feature/Site/SitemapTest.php`, `tests/Unit/Seo/StructuredDataTest.php`

**Interfaces:**
- Consumes: `PageMeta` (Task 2), alle Seiten.
- Produces:
  - Layout rendert: `<link rel="canonical">` = `$meta->canonical ?? url()->current()` (ohne Query, ausser `page` > 1), `og:title`, `og:description`, `og:type`, `og:url`, `og:locale` = `de_DE`, `og:site_name`, `og:image` (absolute `hero`-URL, falls vorhanden), `twitter:card` = `summary_large_image` bzw. `summary`; je Eintrag aus `$meta->jsonLd` ein `<script type="application/ld+json">` (Flags siehe Global Constraints); Brotkrumen zusätzlich als `BreadcrumbList`.
  - `App\Seo\StructuredData`: `article(Article $a): array` (`@type` `NewsArticle` für News, sonst `Article`; `headline`, `datePublished`/`dateModified` ISO 8601, `author` = Liste `Person` mit `display_name`, `image`, `publisher` = `Organization` `config('stvc.site.long_name')`, `mainEntityOfPage`), `episode(Episode $e): array` (`TVEpisode`: `name`, `alternateName` = Originaltitel, `episodeNumber`, `partOfSeason` `TVSeason` `seasonNumber`, `partOfSeries` `TVSeries` `name`, `datePublished` = `aired_de ?? aired_us`, `director`), `breadcrumbs(array $items): array` (`BreadcrumbList`, absolute URLs; letzter Eintrag ohne `item`).
  - `GET /sitemap.xml` (`application/xml; charset=UTF-8`, `Cache-Control: public, max-age=3600`): Startseite, Übersichten, sichtbare Serien, deren Staffeln, Charakterlisten und Galerien, veröffentlichte Episoden/Charaktere/Artikel/Archivseiten (per `lazyById`), Archivbereiche, öffentliche Autoren, `/team`, veröffentlichte Seiten; `lastmod` aus `updated_at` (W3C-Datum); URLs `e()`-escaped. `GET /robots.txt` (`robots`): `User-agent: *`, `Disallow: /admin`, `Disallow: /vorschau`, `Sitemap: {url('/sitemap.xml')}`.

- [ ] **Step 1: Failing Tests**
  - `SeoTest`: `it('renders canonical and open graph for an article')`, `it('strips tracking queries from canonical')` (`?utm_source=x` → ohne), `it('serves trailing slash variants with the canonical url')` (`get('/serien/')` → 200, canonical `/serien`), `it('embeds Article, TVEpisode and BreadcrumbList json-ld')`, `it('cannot break out of json-ld')` (Titel `</script><script>alert(1)</script>` → kein zweites `<script>alert`), `it('uses the excerpt as description')`.
  - `SitemapTest` (inkl. `robots.txt` mit absoluter `Sitemap:`-Zeile): enthält veröffentlichte Episode/Artikel/Seite; enthält keinen Entwurf, keine unsichtbare Serie, keinen anonymisierten Autor, keine unveröffentlichte `Page`; gültiges XML (`simplexml_load_string` ≠ false); konstante Abfrageanzahl bei mehr Inhalten.
  - `StructuredDataTest`: Felder und Typen exakt.
- [ ] **Step 2:** Tests → FAIL.
- [ ] **Step 3:** Implementieren.
- [ ] **Step 4:** Tests → PASS; `ddev composer check` → grün.
- [ ] **Step 5: Commit** – `"Meta-Angaben, strukturierte Daten und Sitemap"`

### Task 16: Linkprüfung und Abnahme mit echten Daten

**Files:**
- Create: `app/Console/Commands/CheckRedirects.php`, `docs/superpowers/notes/2026-12-02-phase1c-uebergaben.md`
- Modify: `README.md` (Abschnitt „Frontend“: Seitentypen, `stvc:check-redirects`, Browser-Tests)
- Test: `tests/Feature/Site/CheckRedirectsCommandTest.php`

**Interfaces:**
- Consumes: `RedirectResolver` (Task 3), alle Seiten.
- Produces: `php artisan stvc:check-redirects {--limit=} {--report=storage/app/redirect-check.json}` – setzt `stvc.redirects.count_hits = false`, schickt jede `from_path` durch den HTTP-Kernel (GET, folgt bis zu 5 internen Weiterleitungen), zählt Endstatus (200, 3xx extern, 404, 5xx), schreibt den Bericht (Zählung + Liste aller nicht-200 mit Kette) und gibt eine Tabelle aus; Exit-Code 1, wenn ein Endstatus 404 oder ≥ 500 ist.

- [ ] **Step 1: Failing Test** – Factory-Redirects auf veröffentlichte Episode (→ 200), auf Entwurf (→ 302 → Übersicht → 200), auf `/gibt-es-nicht` (→ 404): Bericht zählt `200: 2`, `404: 1`, Exit-Code 1; `hits` aller Redirects bleibt 0.
- [ ] **Step 2:** Test → FAIL. **Step 3:** Implementieren. **Step 4:** Test → PASS.
- [ ] **Step 5: Abnahme lokal mit echten Daten** (nicht in Tests): `ddev exec php artisan scout:sync-index-settings && ddev exec php artisan scout:import "App\Models\Article"` (usw. für Episode, Character, ArchivePage); `ddev exec php artisan stvc:check-redirects` → Erwartet: kein 404/5xx bei 16'751 Weiterleitungen (Ausreisser analysieren und entweder Importkonfiguration korrigieren oder als offenen Punkt notieren). Im Browser (`https://stvc.ddev.site`) prüfen und Auffälligkeiten notieren: Startseite, `/serien`, Voyager mit allen Staffeln, eine Episode mit Quoten und Galerie, `/magazin` Seite 1 und letzte Seite (≈ 114 Seiten News), eine Rezension je Typ, ein Jahresrückblick mit Anhang, `/suche?q=Borg`, je in hell und dunkel und auf 375 px Breite. Antwortzeiten der Listen mit Debug-Ausgabe der Abfrageanzahl festhalten.
- [ ] **Step 6:** Übergaben-Notiz für 1d (offene Punkte, Messwerte, Redirect-Bericht in Zahlen, nötige Produktions-Konfiguration: `STVC_LEGACY_SITE_URL`, Scout-Index-Einstellungen, `npm run build` im Deploy), README-Abschnitt.
- [ ] **Step 7:** `ddev composer check` → grün. **Commit** – `"Linkprüfung für Weiterleitungen und Abnahme Phase 1c"`; pushen, `gh pr checks --watch` → alle sechs Jobs `pass`.

### Task 17: Redis für Sessions, Seiten-Cache und Hosting-Anforderungen

> Ergänzt nach Absprache mit dem Auftraggeber (2026-12-02): Hosting bietet Redis und Memcached; entschieden: **nur Redis**, kein Memcached. **Wird vor Task 16 ausgeführt**, damit die Abnahme mit echten Daten das Caching mitprüft.

**Files:**
- Modify: `config/database.php` (Redis-Verbindung `session`, `REDIS_SESSION_DB`, Standard `2`), `config/session.php` (nur über Env), `.env.example` (`SESSION_DRIVER=redis`, `SESSION_CONNECTION=session`, `REDIS_DB=0`, `REDIS_CACHE_DB=1`, `REDIS_SESSION_DB=2`, Kommentar wofür), `phpunit.xml` unverändert (Tests bleiben `array`/`sync`), `README.md` (Abschnitt „Redis“)
- Create: `app/Support/SiteCache.php`, `app/Observers/ContentCacheObserver.php` (oder Registrierung im `AppServiceProvider`), `tests/Feature/Site/SiteCacheTest.php`, `docs/superpowers/notes/2026-12-02-hosting-redis.md`
- Modify: Stellen aus Tasks 2, 5, 6 und 15, die teure, für alle Besucher gleiche Daten laden: Hauptnavigation/Footer (Serien, Intern-Seiten), Startseiten-Blöcke, Serienübersicht, `sitemap.xml`

**Interfaces:**
- Produces:
  - `SiteCache::remember(string $key, Closure $callback): mixed` – Schlüssel wird mit der aktuellen Inhaltsversion präfixiert (`site:v{version}:{key}`), TTL `config('stvc.cache.ttl')` (Standard 600 s). Gibt bei `CACHE_STORE=array` (Tests) dasselbe Verhalten.
  - `SiteCache::flush(): void` – erhöht die Inhaltsversion (`site:version`, `Cache::increment`), damit alle Fragmente auf einmal ungültig werden; keine Tags, kein `Cache::flush()`.
  - Versions-Erhöhung bei `saved`/`deleted`/`restored` von `Article`, `Episode`, `Season`, `Series`, `Character`, `ArchivePage`, `ArchiveSection`, `Page`, `Author`, `Tag`, `Universe` und bei Medien dieser Modelle (Spatie `Media`), ebenso nach `stvc:publish-scheduled` und `stvc:import` (einmal am Ende, nicht pro Datensatz).
  - Config-Schlüssel `stvc.cache.ttl` (in `config/stvc.php`, Ruling P14 erweitert).

- [ ] **Step 1: Failing Tests** – `tests/Feature/Site/SiteCacheTest.php`:
  - `it('serves navigation from cache on the second request')` – zweite Anfrage auf `/` braucht weniger Abfragen als die erste (Abfragezählung).
  - `it('shows a newly published article immediately')` – Startseite aufrufen (cached), Artikel über `PublicationWorkflow::publish()` veröffentlichen, erneut aufrufen → Titel sichtbar.
  - `it('drops an unpublished or deleted article immediately')` – archivieren bzw. löschen → nicht mehr sichtbar, auch nicht in `sitemap.xml`.
  - `it('reflects a renamed series in the navigation')`.
  - `it('bumps the version once per import run')` – Import-Lauf mit Fixtures erhöht `site:version` genau einmal.
  - `it('uses the redis session connection when configured')` – Konfigurationstest: mit `SESSION_DRIVER=redis` zeigt `config('session.connection')` auf `session`, und `config('database.redis.session.database')` ist `2`.
- [ ] **Step 2:** `timeout 300 ddev exec ./vendor/bin/pest tests/Feature/Site/SiteCacheTest.php` → FAIL.
- [ ] **Step 3:** `SiteCache`, Observer/Registrierung, Einbau an den genannten Stellen, Redis-Verbindung `session`, `.env.example`. Lokale `.env` in ddev auf `SESSION_DRIVER=redis` und `SESSION_CONNECTION=session` umstellen (nicht committet; im Report erwähnen).
- [ ] **Step 4:** Tests → PASS; `timeout 900 ddev composer check` → grün. Manuell: `ddev exec php artisan tinker --execute 'echo session()->getHandler()::class;'` zeigt den Redis-Handler; Admin-Login funktioniert weiterhin.
- [ ] **Step 5:** `docs/superpowers/notes/2026-12-02-hosting-redis.md` für Plan 1d: Redis ≥ 7; Persistenz (AOF `appendonly yes`), damit Queue-Aufträge und Sessions einen Neustart überleben; Speicherverhalten: bei **zwei Instanzen** Cache mit `maxmemory-policy allkeys-lru`, Queue/Sessions mit `noeviction`; bei **einer Instanz** `volatile-lru` (alle Cache-Einträge haben eine TTL, Queue/Sessions ohne TTL werden nie verdrängt); Passwort/TLS bzw. nur lokales Netz; benötigte Env-Variablen (`REDIS_HOST`, `REDIS_PASSWORD`, `REDIS_PORT`, `REDIS_DB`, `REDIS_CACHE_DB`, `REDIS_SESSION_DB`, ggf. getrennte Hosts); kein Memcached. README-Abschnitt „Redis“ mit der Zuordnung DB 0 = Queue, 1 = Cache, 2 = Sessions und dem Hinweis, dass `cache:clear` weder Aufträge noch Sessions löscht.
- [ ] **Step 6: Commit** – `"Redis für Sessions, Seiten-Cache mit Inhaltsversion und Hosting-Hinweise"`.
