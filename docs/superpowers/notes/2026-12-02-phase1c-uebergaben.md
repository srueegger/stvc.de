# Phase 1c – Übergaben an die Folgepläne

Stand nach Abschluss von Plan 1c (öffentliches Frontend, Branch `relaunch/phase1c`).
Abnahme lokal mit den importierten Daten am 5. Dezember 2026.

## Offene Punkte (vor dem Livegang lösen)

- **Seiten-Cache mit Redis bricht die Seite (Fehler 500).** `config/cache.php` setzt `serializable_classes => false`; der Seiten-Cache (`App\Support\SiteCache`) legt aber Eloquent-Modelle und Collections ab (Footer-Seiten, Startseiten-Blöcke, Serienübersicht, Magazin-Filter). Beim Lesen aus Redis entstehen `__PHP_Incomplete_Class`-Objekte: Der erste Aufruf nach einer Versionserhöhung liefert 200, jeder weitere 500 – wegen des Footers auf jeder Seite. Die Tests merken es nicht, weil sie mit `CACHE_STORE=array` laufen (keine Serialisierung). Lösung offen: entweder nur Skalare/Arrays cachen (z. B. IDs bzw. fertige Arrays) oder die nötigen Klassen in `serializable_classes` erlauben; dazu ein Test, der den Cache mit Serialisierung prüft. Die Abnahme unten lief deshalb lokal mit `CACHE_STORE=array`.
- **Weiterleitungen auf Unveröffentlichtes:** 38 der 16'751 Weiterleitungen zeigen auf Inhalte, die (noch) nicht öffentlich sind, und enden per 302 auf einer Übersicht: 24 auf Artikel-Entwürfe (→ `/magazin/news`), 2 auf Episoden-Entwürfe (→ Serienseite), 12 auf noch nicht veröffentlichte Seiten der Redaktion (→ Startseite, Ruling P26). Erledigt sich mit dem Veröffentlichen der Seiten (Impressum usw.) bzw. ist redaktionelle Entscheidung.
- **Startseiten-Rezension ohne Titelbild:** Die neueste Rezension hat kein Bild und zeigt den gestalteten Platzhalter. Kein Fehler, aber prominent auf der Startseite.

## Messwerte

**Linkprüfung** (`stvc:check-redirects`, alle 16'751 Weiterleitungen, alle mit Status 301 gespeichert):

| Endstatus | Anzahl |
|-----------|--------|
| 200 | 16'751 |
| 3xx extern | 0 |
| 404 | 0 |
| 5xx | 0 |
| andere | 0 |

Ziele der Weiterleitungen: 16'660 auf öffentliche Inhalte, 38 auf nicht öffentliche Inhalte (siehe oben, enden auf einer Übersicht), 22 direkt auf die Startseite, 31 auf Übersichten (`/magazin` 26, `/serien` 3, `/archiv` 2), 0 extern. Keine Ausreisser mit 404/5xx, an der Importkonfiguration war nichts zu korrigieren.

**Abfragen und Antwortzeiten** (ein Prozess, HTTP-Kernel, Cache `array`, Seiten-Fragmente nach dem ersten Aufruf im Speicher; Zeiten ohne Netzwerk):

| Seite | Abfragen | Zeit |
|-------|----------|------|
| `/` | 14 | 38 ms |
| `/serien` | 3 | 14 ms |
| `/serien/raumschiff-voyager` (7 Staffeln) | 11 | 20 ms |
| `/serien/raumschiff-voyager/staffel-7` | 9 | 7 ms |
| `/serien/raumschiff-voyager/galerie` | 3 | 16 ms |
| `/serien/raumschiff-voyager/charaktere` | 4 | 5 ms |
| `/magazin` (Seite 1 / letzte Seite 122) | 5 / 3 | 17 / 7 ms |
| `/magazin/news` (Seite 1 / letzte Seite 111) | 3 / 3 | 10 / 8 ms |
| `/magazin/rezensionen` | 3 | 9 ms |
| `/archiv`, `/archiv/jahresrueckblicke` | 1, 3 | 1, 2 ms |
| `/team` | 1 | 1 ms |
| `/suche?q=Borg` | 11 | 42 ms |

**Browser** (Chromium headless gegen `https://stvc.ddev.site`, je hell und dunkel, 1280 px und 375 px): Startseite, `/serien`, Voyager mit allen Staffeln, Staffel 7, eine Episode mit Quoten und Galerie, `/magazin` und `/magazin/news` je Seite 1 und letzte Seite, eine Rezension je Typ (Buch, Film, Spiel), ein Jahresrückblick mit Anhang, `/suche?q=Borg`. Alle 56 Aufrufe: Status 200, keine Konsolenfehler, kein horizontales Scrollen, genau eine `h1`, keine kaputten Bilder, Farbschema korrekt übernommen.

## Plan 1d – Livegang

- **Cache-Fehler oben beheben**, bevor `CACHE_STORE=redis` produktiv geht.
- `STVC_LEGACY_SITE_URL` setzen (Community-Kasten der Startseite verlinkt die archivierte Alt-Seite; leer = kein Link).
- Suche: nach dem Deploy `php artisan scout:sync-index-settings`, bei leerem Index `php artisan scout:import` je Modell (Article, Episode, Character, ArchivePage); Queue-Worker für `SCOUT_QUEUE=true`. Hinweis: über `ddev exec` gehen die Backslashes in `"App\Models\Article"` verloren – dort den Kurznamen (`scout:import Article`) verwenden.
- Deploy: `npm ci && npm run build` (sonst fehlen CSS/JS), `php artisan migrate --force`, `StructureSeeder` (legt die Seiten Impressum, Datenschutz, Kontakt, Community als Entwurf an).
- Seiten der Redaktion (Impressum, Datenschutz, Kontakt, Community) füllen und veröffentlichen.
- Nach dem Produktionsimport `php artisan stvc:check-redirects` laufen lassen; erwartet: kein 404/5xx.
- Scheduler (`schedule:run` jede Minute) und Queue-Worker (Bildvarianten, Suchindex) wie in README.

## Später / Phase 2

- Die Abnahme deckt Stichproben ab; eine automatisierte Prüfung aller Inhaltsseiten (analog zur Linkprüfung über die Sitemap) wäre ein günstiger nächster Schritt.
