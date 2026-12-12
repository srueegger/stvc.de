# Phase 1c – Entscheidungen und offene Punkte

Stand: 2026-12-05, Abschluss Plan 1c (`relaunch/phase1c`). Ergänzt die Übergaben-Notiz `2026-12-02-phase1c-uebergaben.md`.
Während der Umsetzung habe ich die folgenden Entscheidungen ohne Rückfrage getroffen (Vorgabe „Umsetzen ohne weitere Rückfragen“). Jede ist korrigierbar; „Kosten“ nennt, was es kostet, falls sie falsch ist.

## Entscheidungen (P1–P34)

- P1 [T7] Ruling: Route series.film bekommt where('episode','(?!charaktere$|galerie$)[^/]+') — sonst verschluckt sie /charaktere und /galerie — Kosten: keine
- P2 [T4,T5-T15] Ruling: pages.show (/{page}) schliesst Page::RESERVED_SLUGS per where-Regex aus UND bleibt zuletzt registriert; alle späteren Routen werden oberhalb von pages.show eingefügt — Catch-all würde /serien usw. verdecken — Kosten: keine
- P3 [T8] Ruling: kanonische Charakter-URL = erste SICHTBARE Serie über neuen Helfer (z. B. ContentUrl::characterIn($character, $series) / canonicalFor), ContentUrl::for(Character) bleibt unverändert — 301 darf nicht auf 404 zeigen — Kosten: ein zusätzlicher Helfer
- P4 [T3] Ruling: Test 'decides publicity' setzt is_public_profile/is_anonymized per create([...]); Factory-States bleiben in T10 — Kosten: keine
- P5 [T4] Ruling: Footer-Liste "Intern" (Page::footer()) entfällt im bare-Modus (0 Abfragen auf der 500-Seite) — Kosten: keine
- P6 [T1] Ruling: Smoke-Test für assertAccessible nutzt /admin/login statt /up (Laravel-/up lädt CDN-Tailwind und Bunny-Fonts) — Kosten: falls Filament-Login nicht AA-konform ist, eigene Test-Route
- P7 [T3] Ruling: RedirectResolver wandelt nicht-UTF-8-Bytes (Latin-1, z. B. %FC) nach UTF-8 vor dem Lookup; Test speichert UTF-8 'ü' und fragt %FC an; zusätzlich Testfall index.php — Kosten: keine
- P8 [T3] Ruling: Spec 5.6 bindend: Pfade, deren erstes Segment kein Präfix der neuen Seite ist, landen nie auf 404 — Ahnenpfad-Treffer, sonst Ordner→Übersicht-Zuordnung (config stvc.redirects.legacy_folders, z. B. voyager/tng/ds9/serienguide→/serien, artikel→/magazin, dossiers/technikcenter→/archiv), sonst Startseite, jeweils 302; unbekannte Pfade unter neuen Präfixen bleiben 404 — Kosten: grobe Ziele für exotische Altpfade
  - Nachtrag 2026-12-12 (Fix 5, Commit 03b1238): Der Rückfall (Ahnenpfad, Ordner-Übersicht, Startseite) gilt nur noch für echte Altpfade, also Pfade mit einer Endung aus `RedirectResolver::LEGACY_EXTENSIONS` oder unter einem Ordner aus `stvc.redirects.legacy_folders`. Alle anderen unbekannten Pfade (z. B. `/gibt-es-nicht`, `/wp-admin/…`, `/.well-known/…`) liefern die 404-Seite. `stvc:check-redirects`: alle 16'751 gespeicherten Weiterleitungen enden weiter auf 200. Fix-Runde 1 (Commit c86b737): `legacy_folders` umfasst jetzt alle Wurzelordner der alten Webroot und die Rewrite-Präfixe der `.htaccess` (u. a. `community`, `blogs`, `downloads`, `diesunddas`, `fremdeingriffe`, `news`); Community-Bereiche gehen vorerst per 302 auf `/`.
- P9 [T9] Ruling: ArticleType::pluralLabel() in T9 (News, Kolumnen, Rezensionen, Specials) — Kosten: keine
- P10 [T10,T14] Ruling: T10 definiert den Datenvertrag der View site.magazine.article (Variablen im Report dokumentieren), Datum/Canonical/slug_year null-sicher für Entwürfe — Kosten: keine
- P11 [T5] Ruling: N+1-Test legt vor der ersten Anfrage Datensätze an; Kacheln laden Series::media eager — Kosten: keine
- P12 [T9,T10] Ruling: ContentUrl::magazine(?ArticleType $type = null, ?Series $series = null, ?Tag $tag = null) in T9; T10 nutzt ihn für Tag-Links — Kosten: keine
- P13 [T9] Ruling: MagazineList überschreibt paginationView() mit einer Livewire-tauglichen Variante der Seiten-Pagination — Kosten: keine
- P14 [T2] Ruling: T2 legt alle config/stvc.php-Schlüssel an (site, per_page, review_scales, search, legacy_site_url, redirects) — spätere Tasks ergänzen Werte, keine neuen Schlüssel ohne Ruling — Kosten: keine
- P15 [T2] Ruling: T2 bekommt Browser-Test bei 375 px mit sehr langem Wort ohne horizontales Scrollen — Kosten: keine
- P16 [T2] Ruling: Theme-Skript-Test prüft Position vor der @vite-Ausgabe; zusätzlicher Feature-Test x-media.cover ohne Medien → Platzhalter — Kosten: keine
- P17 [T2,T3,T5,T14] Ruling: schwache Tests schärfen: Drittanbieter-Check verlangt >0 geprüfte Ressourcen; T3 non-GET exakt 405 oder 404 je nach tatsächlichem Laravel-Verhalten, festgelegt; T5 Negativtest weglassen; T14-Duplikat weglassen — Kosten: keine
- P18 [T2] Ruling: PageMeta::fullTitle nutzt config('stvc.site.name') — Kosten: keine
- P19 [T5,T6,T9,T10,T12] Ruling: Sortierungen: News published_at desc, id desc; Universen sort, id; Staffeln number, id; Team/Tags/Serienfilter name, id; "Aktuelle News" published_at desc, id desc — Kosten: keine
- P20 [T5,T6] Ruling: legacy_site_url nur http/https mit rel="noopener"; Galerie-Links über MediaUrls — Kosten: keine
- P21 [T10,T15] Ruling: Unit-Tests, die App/DB brauchen, binden uses(TestCase::class, RefreshDatabase::class) wie ContentUrlTest — Kosten: keine
- P22 [T3] Ruling: ContentResolver-Singleton in AppServiceProvider (in Files aufnehmen); Formular-Test in AdminResourcesTest.php — Kosten: keine
- P23 [T1,T13] Ruling: README-Änderungen an den echten Stand anpassen: Setup-Testbefehl über composer test (ohne Browser-Suite) bzw. composer test:browser; keine Zahl "sechs Prüfungen", sondern Job-Liste; Suche-Abschnitt ergänzen statt neu — Kosten: keine
- P24 [T5] Ruling: Excerpt-Fallback mit filled($lead) ? $lead : $body — Kosten: keine
- P25 [T2] Ruling: helle Tokens so abdunkeln, dass Text auf Bändern AA (4.5:1) erfüllt (z. B. --kicker, --muted3); Browser-A11y-Tests sind der Beleg — Kosten: leichte Farbabweichung vom Entwurf
- P26 [T3,T4] Ruling: abort(404) für Seiten ausserhalb der SITE_PREFIXES (z. B. unveröffentlichte Page /impressum, /community) darf per Fallback 302 auf / gehen statt 404 — keine Informationspreisgabe, vor Livegang veröffentlicht; Spec 5.6 'nie 404' wiegt schwerer — Kosten: Entwürfe zeigen Startseite statt 404
  - Nachtrag 2026-12-12 (Fix 5, Commit 03b1238): bleibt die bewusste Ausnahme. Eine bestehende, unveröffentlichte Seite ausserhalb der Präfixe (z. B. `/impressum`) geht weiter per 302 auf `/`, auch ohne Altendung; unbekannte Pfade ohne Altendung liefern dagegen 404.
- P27 [T3] Ruling: TARGET_PATTERN bekommt den D-Modifier (Plan verlangte das Muster wortgleich; Sicherheit wiegt schwerer) — Kosten: keine
- P28 [T9, alle Livewire-Listen] Ruling: Seite ausserhalb des Bereichs zeigt Leerzustand mit "Zur ersten Seite" (wie Brief), aber mit robots noindex — vermeidet indexierte Soft-404 — Kosten: keine
- P29 [T10] Ruling: Erscheinungsdatum in ReviewFacts nur bei vollem Y-m-d formatieren, sonst Rohtext — sonst zeigt "2021" das heutige Datum — Kosten: keine
- P30 [T10, alle Folgetasks] Ruling: keine generisch benannten globalen Test-Helfer (Cannot-redeclare-Risiko); eindeutig präfixen oder zentral in tests/Pest.php — Kosten: keine
- P31 [T12] Ruling: Autoren-Link-Regel nur an einer Stelle: ContentResolver::isPublic(Author) liest das vorgeladene has_published_articles, falls vorhanden (oder gemeinsame Author-Methode); ArticlePage ruft diese Stelle auf; Paritätstest Resolver vs. Artikelseite inkl. Autor ohne Profil mit nur Entwurf/geplantem Artikel — Kosten: keine
- P32 [T12, Galerie, Archiv] Ruling: Listenseiten ab Seite 2 bleiben noindex (einheitlich mit Galerie und Archivsektion); Inhalte bleiben über Magazin und eigene Seiten indexierbar — Kosten: tiefe Listenseiten nicht im Index
- P33 [T15] Ruling: Canonical nur dort mit ?page, wo die View paginiert und indexierbar ist; sonst ohne Query — Kosten: keine
- P34 [T17] Ruling: SiteCache mit CACHE_STORE=redis bricht (serializable_classes=false, Modelle im Cache → 500 ab 2. Aufruf). Fix in Task 17 nachgezogen: Werte im Cache bleiben nach config/cache.php serializable_classes-Hardening sicher (Allow-List nur der nötigen Klassen ODER nur Arrays/Skalare cachen, Implementer wählt mit Begründung); Pflicht: Test, der SiteCache gegen einen serialisierenden Store mit Produktions-serializable_classes laufen lässt — Kosten falls falsch: Live-Seite 500 nach Cache-Warmup.

### Abschlussreview: bewusst nicht beurteilt

- Gleiche Herkunft von Archiv-Anhängen (HTML/SVG unter `/storage`): gehört zu den Upload-Regeln der Medienverwaltung, nicht zu 1c — Ruling: beim Upload in Phase 2 bzw. 1d Dateitypen für Anhänge auf unkritische Formate begrenzen — Kosten falls falsch: gespeicherte XSS über hochgeladene Anhänge.
- Produktions-Webserver, TLS, Trusted Proxies, Domain-Weiterleitungen: Thema 1d; was 1c übergeben muss, steht in der Übergaben-Notiz — Kosten: keine für 1c.
- Optische Treue zum Entwurf: Spec verlangt nicht pixelgenau; bleibt Sichtprüfung durch den Betreiber — Kosten: Nacharbeit am Design.
- Relevanz/Ranking der Suche: nicht spezifiziert, Sichtbarkeit und Robustheit sind getestet — Kosten: Feinjustierung der Meilisearch-Einstellungen.
- Lastverhalten: nur Einzelmessungen (1–14 Abfragen pro Seite, Seiten-Cache) — Kosten: Lasttest in 1d.
- Vorschau: unbekannte Artikel-ID ergibt 404 vor 403 (Bestand aus 1b), Existenz einer ID ablesbar — ohne praktische Folgen, bleibt.

## Offene Punkte

### Vor dem Livegang (1d) beheben

- Excerpt/plainText verschluckt Text zwischen `<` und `>` (Teaser, Meta-Beschreibung, Suchindex) – vor dem Produktions-`scout:import`. — **erledigt** (Branch `relaunch/phase1c-fixes`, Commit 922cc48; gemeinsamer Helfer `App\Support\PlainText`).
- Suche liefert 500, wenn Meilisearch nicht erreichbar ist (`app/Search/GroupedSearch.php`): Ausnahme fangen, Hinweis „Suche gerade nicht verfügbar“. — **erledigt** (Branch `relaunch/phase1c-fixes`, Commit 87a82be; Status 200).
- Seitenlinks der Pagination auf Autoren-, Archivsektions- und Galerieseiten übernehmen den Host-Header (`Paginator::currentPathResolver` bzw. `trustHosts()`); dort fehlt auch `onEachSide(1)`. — **erledigt** (Branch `relaunch/phase1c-fixes`, Commit cfae35f).
- Unbekannte Pfade ausserhalb der neuen Präfixe gehen per 302 auf `/` (P8/P26), auch `/wp-login.php` oder Tippfehler: Fallback nur für Altendungen und bekannte Altordner, sonst 404 – Entscheidung des Betreibers. — **erledigt** (Branch `relaunch/phase1c-fixes`, Commit 03b1238; siehe Nachtrag P8/P26).
- Formularregel „Ziel ≠ Quelle“ gegen Weiterleitungsschleifen; Slugs bestehender Seiten (`community`, `impressum`) gegen Umbenennen sichern. — **erledigt** (Branch `relaunch/phase1c-fixes`, Commits f1515c4 und b72c41a; Systemseiten `Page::SYSTEM_SLUGS` auch nicht löschbar).
- Alt-Text der Artikelbilder ist die Rubrik statt Titel bzw. `alt=""`; 404-Seite: zwei Such-Landmarks mit `aria-label`. — **erledigt** (Branch `relaunch/phase1c-fixes`, Commits edef3ea und 05d7f0b).
- Gestaltete Fehlerseiten für 4xx/5xx-Fallback (z. B. 400 bei `%FF` in Charakter-URLs). — **erledigt** (Branch `relaunch/phase1c-fixes`, Commit 4ea7731).
- `REDIS_SESSION_URL` fällt auf `REDIS_URL` zurück (Sessions könnten in der Queue-DB landen); jede öffentliche Seite startet eine Session (auch Sitemap) – Hosting-Entscheidung. — Rückfall **erledigt** (Branch `relaunch/phase1c-fixes`, Commit 4a25325); Sessions auf öffentlichen Seiten bleiben offen (Hosting-Entscheidung).
- Meta-Beschreibung der Teamseite nennt „Star Trek Virtual Club“ statt `config('stvc.site.long_name')`; Brotkrumen uneinheitlich („Start“, Autorenseite ohne „Team“). — **erledigt** (Branch `relaunch/phase1c-fixes`, Commits 8f334e1 und 2cbc632).

### Zurückgestellt (Kleinigkeiten, an echten Daten geprüft ohne Auswirkung)

- T1: Playwright-Version doppelt gepinnt (package.json + Dockerfile) — Dependabot-Update braucht Dockerfile-Anpassung
- T1: test:browser reicht Zusatzargumente nicht durch
- T1: Smoke-Test hängt an Filament-Text "Melden Sie sich an."
- T1: README nennt nicht, dass composer check Chromium braucht
- T2: Excerpt dupliziert PublishedSearchable::plainText (gemeinsamer Helfer) — **erledigt** (Branch `relaunch/phase1c-fixes`, Commit 922cc48)
- T2: Excerpt/plainText verschluckt Text zwischen "&lt;" und "&gt;" ("a < b und c > d" → "a d") — betrifft auch Suchindex — **erledigt** (Branch `relaunch/phase1c-fixes`, Commit 922cc48)
- T2: Excerpt bei Wort ohne Leerzeichen 1 Zeichen über Limit — **erledigt** (Branch `relaunch/phase1c-fixes`, Commit 922cc48)
- T2: CSS-String-Test überflüssig neben P15-Browser-Test
- T2: Blade-Facade-Import in zwei Feature-Tests fehlt
- T2: 404-Seite zwei Such-Landmarks ohne aria-label (axe landmark-unique, moderate) — **erledigt** (Branch `relaunch/phase1c-fixes`, Commit 05d7f0b)
- T2: mobil Nav-Hover nur untere Linie orange
- T2: playwright run-server bleibt nach ddev exec zurück — Aufräumschritt in test:browser
- T3: Redaktion kann Weiterleitungsschleifen anlegen (/a → /a) — Formularregel Ziel ≠ Quelle — **erledigt** (Branch `relaunch/phase1c-fixes`, Commit f1515c4)
- T3: /favicon.ico, /robots.txt, /.well-known/* → 302 / bis die Dateien existieren (robots.txt kommt in T15) — `/.well-known/*` liefert seit Fix 5 (Commit 03b1238) 404; `/favicon.ico` liegt in `public/`, `/robots.txt` hat eine eigene Route
- T3: lowercased() dekodiert %2F zu Pfadtrenner (kosmetisch)
- T4: Slug bestehender Seiten editierbar — Umbenennen von "community" bricht den Startseiten-Kasten — **erledigt** (Branch `relaunch/phase1c-fixes`, Commit b72c41a)
- T4: fallbackFor mit redundantem Page-Zweig; PagesTable defaultSort ohne id; Autorisierung nur für Index getestet
- T5: datetime-Attribut ISO-8601 statt Y-m-d (Global Constraint)
- T5: neuester Artikel als Rezension/Fokus erscheint doppelt (Aufmacher + Seitenleiste)
- T5: Einrückung schliessender </div> in home.blade.php
- T6: Alt-Text und figcaption/aria-label doppelt bei Bildunterschrift; galleryCount zweite Abfrage; PageTest-Assertion unspezifisch
- T7: EpisodeController::one() überflüssig; prev/next-Closures doppelt; Film ohne number_overall ohne Nachbarn; SeasonController 4 statt 2 min/max-Abfragen; Staffel-Tabs zeigen Staffeln ohne veröffentlichte Episoden; N+1-Test prüft Cover nicht
- T8: Listen-N+1-Test ohne Medien; Galerie-sortBy-Syntax uneinheitlich
- T8: CharacterController sortBy-Syntax; toter @else-Zweig
- T9: kein Test für Entwurf in gefilterter Serie/Tag; basename(ContentUrl::articleType()) dreifach + verschachtelter Ternary (Helfer ContentUrl::segment); Optionsabfragen bei jedem Livewire-Update; Zurück-Taste nicht getestet; Pagination-Fenster zeigt zwei Randseiten (onEachSide(1); Autoren-, Archivsektions- und Galerieseiten erledigt in Commit cfae35f); kein sauberer RED-Lauf
- T9: noindex nur im Server-Render, nicht nach Livewire-Update; @stack('head') gibt roh aus (nur literale Pushes zulassen)
- T10: Datenschutztest prüft Slug-Abwesenheit des anonymisierten Autors nicht; Seitenleisten-Test prüft Reihenfolge/geplante News nicht; Float-Teilwertungen verlieren Skala/deutsches Format
- T11: ArchiveTest assertSee('120') zu schwach; expect($other->exists) nutzlos; keine Tests für leere Sektion ?page=2 und Sektion mit nur Entwürfen
- T12: noindex ab Seite 2 ohne Test; Test "kein Bild ohne öffentliches Profil" schwach; Sitemap/JSON-LD-Datenschutz in T15 prüfen
- T13: Charakter-Kontext nutzt Relationsreihenfolge statt sort,id; Header-Suchformular auf /suche nicht vorbelegt
- T13: fester Faktor OVERFETCH=3 begrenzt den Fix bei sehr vielen versteckten Treffern
- T14: kein Regressionstest, dass öffentliche Artikel kein referrer-Meta ausgeben
- T15: episodeNumber 0 bei fehlender Nummer; Breadcrumb-Mittelglied ohne URL ohne item (Autorenseite hat seit Commit 2cbc632 das Mittelglied „Team“ mit URL); Archivsektionen ohne veröffentlichte Seiten in der Sitemap; Sitemap/robots laufen durch Session-Middleware (Set-Cookie verhindert Shared-Cache)
- T15: Layout prüft "noindex"-Teilstring im head-Stack (fragil, redundant); toter $pageQuery-Assignment in MagazineList; kein Test für /magazin/{typ}?page=2 und og:url
- T17: Fix-Runde 1 re-review clean (Minors: Variablenname $env_, REDIS_URL/HOST nicht zurückgesetzt, Request-End-Bump ungetestet, Version pro Fragment gelesen, array-Store ohne Serialisierung)
- T16: complete (commits dab8757..3d5f5bd, review clean). Minors deferred: Schleife/>5 Hops endet als "andere" mit Exit 0 ungetestet; gleiche Domain andere Schema/Port zählt extern; rawurldecode+encode doppelt bei wörtlichem %XX; kein mehrstufiger Testfall.
- T17: Fix-Runde 2 re-review clean (commits 3d5f5bd..1c6dd5a). Minors deferred: SiteCache bei nicht passender Klasse still Array statt LogicException (1d: Deploy muss Cache leeren/Version erhöhen); kein Zyklenschutz in encode(); Laufzeitzustand (append/hidden/setTable) geht verloren – Docblock; retrieved-Event; /magazin+/sitemap ohne Abfragezahl-Test.
- Final: re-review clean (I1-I4 behoben; Minor: error_page 404 bleibt, ddev-nginx-Kopie ohne Upgrades)
