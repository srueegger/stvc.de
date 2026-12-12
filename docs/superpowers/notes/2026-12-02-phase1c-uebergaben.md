# Phase 1c – Übergaben an die Folgepläne

Stand nach Abschluss von Plan 1c (öffentliches Frontend, Branch `relaunch/phase1c`) inklusive
der Fixes aus dem abschliessenden Review. Abnahme lokal mit den importierten Daten am 5. Dezember 2026.

## Offene Punkte (vor dem Livegang lösen)

- **Erledigt – Seiten-Cache mit Redis (Fehler 500 ab dem zweiten Aufruf).** Behoben mit Commit 1c6dd5a (Ruling P34): Der Seiten-Cache legt nur noch Skalare und Arrays ab, Modelle als Schnappschuss; ein Test prüft ihn gegen einen serialisierenden Store mit den Produktions-`serializable_classes`. Live-Probe mit `CACHE_STORE=redis`: `/`, `/serien`, `/magazin`, Voyager, `/sitemap.xml`, `/team`, `/suche` je dreimal hintereinander 200.
- **Erledigt – Seiten-Cache verfiel jede Minute.** `stvc:publish-scheduled` erhöhte die Cache-Version bei jedem Scheduler-Lauf, auch ohne fällige Inhalte. Jetzt erhöht `SiteCache::deferred()` die Version nur, wenn im Lauf tatsächlich etwas geändert wurde (gilt auch für Importe).
- **Weiterleitungen auf Unveröffentlichtes:** 38 der 16'751 Weiterleitungen zeigen auf Inhalte, die (noch) nicht öffentlich sind, und enden per 302 auf einer Übersicht: 24 auf Artikel-Entwürfe (→ `/magazin/news`), 2 auf Episoden-Entwürfe (→ Serienseite), 12 auf noch nicht veröffentlichte Seiten der Redaktion (→ Startseite, Ruling P26). Erledigt sich mit dem Veröffentlichen der Seiten (Impressum usw.) bzw. ist redaktionelle Entscheidung.
- **Startseiten-Rezension ohne Titelbild:** Die neueste Rezension hat kein Bild und zeigt den gestalteten Platzhalter. Kein Fehler, aber prominent auf der Startseite.
- **Zurückgestellte Kleinigkeiten, die vor dem Livegang erledigt sein sollen** (aus dem Ledger, bestätigt im abschliessenden Review):
  - Excerpt/`plainText` verschluckt Text zwischen einem wörtlichen `<` und dem nächsten `>`. Betrifft Teaser, Meta-Beschreibungen und den Suchindex. Vor dem Produktions-`scout:import` beheben, sonst muss neu indexiert werden.
  - Formularregel „Ziel ≠ Quelle“ für Weiterleitungen (gegen Schleifen), bevor die Redaktion Weiterleitungen pflegt.
  - Slug bestehender Seiten (v. a. `community`, `impressum`) gegen versehentliches Umbenennen sichern.
  - Die zwei Such-Landmarks auf der 404-Seite mit eindeutigem `aria-label` versehen.

## Grenzen der Abnahme

- Die Linkprüfung und die Messwerte unten liefen mit `CACHE_STORE=array` und **am Webserver vorbei**: `stvc:check-redirects` schickt die Anfragen direkt in den HTTP-Kernel. Dadurch blieb unbemerkt, dass nginx mit dem üblichen PHP-Block alle `.php`-Altlinks (7'952 der 16'751 Weiterleitungen) mit 404 beantwortet. Das ist lokal behoben (eigene `.ddev/nginx_full/nginx-site.conf`) und muss in Produktion genauso umgesetzt werden (siehe Plan 1d).
- **Beleg über nginx** (curl im Web-Container gegen `https://stvc.ddev.site`, nach `ddev restart`, Redis-Cache aktiv):
  - 250 zufällige `.php`-Weiterleitungen aus der Datenbank: 249 × 301 auf das gespeicherte Ziel und danach 200; 1 × 302 auf `/magazin/news` und danach 200, weil das Ziel ein Artikel-Entwurf ist (gewolltes Verhalten, siehe Weiterleitungen auf Unveröffentlichtes). Kein 404, kein 5xx.
  - Je 20 zufällige `.stvc`- und `.htm(l)`-Weiterleitungen: 40 × 301, danach 200.
  - `/robots.txt` und `/sitemap.xml`: 200 (von Laravel geliefert).
  - Einzelproben: `/artikel/buchrezensionen/buchrezension_1.php` → 301, `/ressorts.php?ressortnummer=6` → 301, `/voyager/index.php` → 302 `/serien`, `/artikel/news/unbekannt.php` → 302 `/magazin`, `/index.php/magazin` → 200.
  - Nebenwirkung: Die Proben erhöhen lokal `hits`/`last_hit_at` der getroffenen Weiterleitungen.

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

- **nginx-vHost (Pflicht):** `.php`-Adressen ohne echte Datei an Laravel weiterreichen, mit dem Status, den Laravel liefert. Sonst enden alle `.php`-Altlinks mit 404 (nginx fängt nicht existierende Skripte ab und behält bei `error_page 404 /index.php` den Status 404; der Browser folgt dem `Location` dann nicht). Vorlage ist `.ddev/nginx_full/nginx-site.conf`, im PHP-Block:

  ```nginx
  location ~ [^/]\.php(/|$) {
      fastcgi_split_path_info ^(.+?\.php)(/.*)$;
      # $uri prüfen, nicht $fastcgi_script_name (wird je Anfrage zwischengespeichert,
      # nach dem rewrite entstünde eine Schleife).
      if (!-f $document_root$uri) {
          rewrite ^ /index.php last;
      }
      # … übliche fastcgi-Parameter, SCRIPT_FILENAME $document_root$fastcgi_script_name …
  }
  ```

  Gleichwertig ist das Laravel-Muster mit `location ~ ^/index\.php(/|$)` als einzigem PHP-Block, solange keine weitere `.php`-Datei in `public/` liegt. Danach die Linkprüfung über HTTP wiederholen (curl-Stichprobe je Endung `.php/.stvc/.htm/.html` gegen Staging, wie oben).
- **nginx: `/robots.txt` und `*.xml` nicht statisch abfangen.** Beide liefert Laravel (`public/robots.txt` ist gelöscht, die Sitemap ist eine Route). Keine `location`-Regeln mit `try_files $uri =404` o. Ä. für diese Pfade.
- **Signierte Vorschau-Links** gelten nur auf dem `APP_URL`-Host. `APP_URL` muss die öffentliche https-Adresse sein; Trusted Proxies so einstellen, dass Laravel hinter dem Proxy Schema und Host richtig erkennt, sonst schlägt die Signaturprüfung fehl.
- **Beim Deploy den Seiten-Cache ungültig machen:** Seiten-Cache-Version erhöhen (`App\Support\SiteCache::flush()`) oder `php artisan cache:clear`. Sonst können Schnappschüsse mit alten Klassen- oder Spaltennamen (z. B. nach dem Umbenennen einer Modellklasse) bis zum Ablauf der TTL ausgeliefert werden.
- **Spec 5.6a – alte Community-URLs:** Sie sollen per 302 auf `alt.stvc.de` gehen, mit erhaltenem Pfad. Heute fängt sie der Fallback (Ruling P8) und schickt sie auf die Startseite. 1d braucht dafür eine Regel vor dem Fallback, die den Pfad übernimmt; `legacy_folders` kennt nur feste Ziele.
- `STVC_LEGACY_SITE_URL` setzen (Community-Kasten der Startseite verlinkt die archivierte Alt-Seite; leer = kein Link).
- Suche: nach dem Deploy `php artisan scout:sync-index-settings`, bei leerem Index `php artisan scout:import` je Modell (Article, Episode, Character, ArchivePage); Queue-Worker für `SCOUT_QUEUE=true`. Hinweis: über `ddev exec` gehen die Backslashes in `"App\Models\Article"` verloren – dort den Kurznamen (`scout:import Article`) verwenden.
- Deploy: `npm ci && npm run build` (sonst fehlen CSS/JS), `php artisan migrate --force`, `StructureSeeder` (legt die Seiten Impressum, Datenschutz, Kontakt, Community als Entwurf an).
- Seiten der Redaktion (Impressum, Datenschutz, Kontakt, Community) füllen und veröffentlichen.
- Nach dem Produktionsimport `php artisan stvc:check-redirects` laufen lassen; erwartet: kein 404/5xx.
- Scheduler (`schedule:run` jede Minute) und Queue-Worker (Bildvarianten, Suchindex) wie in README.

## Später / Phase 2

- Die Abnahme deckt Stichproben ab; eine automatisierte Prüfung aller Inhaltsseiten (analog zur Linkprüfung über die Sitemap) wäre ein günstiger nächster Schritt.
- Weitere kleinere Funde aus dem abschliessenden Review, die folgen können: Seitenlinks der Pagination aus dem Host-Header (Autor, Archivsektion, Galerie; `trustHosts` bzw. `Paginator::currentPathResolver`), Suche liefert 500 bei nicht erreichbarem Meilisearch, Alt-Text der Artikelkarten (Rubrik statt Titel), Projektname in der Meta-Beschreibung der Teamseite, `onEachSide(1)` ausserhalb des Magazins, gestaltete 4xx-Fallback-Seite, Startseiten-Fallback nur für echte Altpfade (sonst 404), einheitliche Brotkrumen, `REDIS_SESSION_URL` ohne Rückfall auf `REDIS_URL`, Sessions für öffentliche GETs.
