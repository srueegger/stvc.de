# STVC

Website des STVC (Laravel + Filament), lokale Entwicklung mit ddev.

## Setup

```sh
ddev start                      # legt auch die Test-Datenbank "test" (utf8mb4) an
ddev composer install
cp .env.example .env && ddev artisan key:generate
ddev artisan migrate --seed     # Rollen + Strukturdaten; lokal zusätzlich Demo-Daten
ddev artisan storage:link       # public/storage -> storage/app/public, sonst liefert der Server keine Bilder aus
ddev artisan filament:assets    # Filament-Assets veröffentlichen (falls nötig)
ddev npm install && ddev npm run build   # nur falls Frontend-Assets benötigt werden
ddev exec npx playwright install chromium  # Browser für die Browser-Tests, nach jedem npm install/npm ci erneut
ddev composer test              # Unit- und Feature-Tests gegen MariaDB (Datenbank "test")
ddev composer test:browser      # Browser-Tests (Playwright/Chromium) mit Barrierefreiheitsprüfung
```

Die Systembibliotheken für Chromium bringt `.ddev/web-build/Dockerfile.playwright` mit (wirkt nach `ddev restart`). Chromium selbst liegt unter `node_modules/.playwright` (`PLAYWRIGHT_BROWSERS_PATH` in `.ddev/config.yaml`) und muss deshalb nach jedem `ddev npm install` bzw. `ddev npm ci` neu installiert werden.

Der Admin-Bereich liegt unter `/admin`.

### Seed-Daten

- `StructureSeeder` (alle Umgebungen, idempotent): Universen "Star Trek" und "Weitere Sci-Fi" sowie die Archiv-Bereiche Technikcenter, Jahresrückblicke, Kochrezepte, STVC-Geschichte. Legt keine Serien an.
- `DemoSeeder` (nur `APP_ENV=local`): drei Demo-Teammitglieder (`admin@stvc.test`, `chef@stvc.test`, `redakteur@stvc.test`; Passwort aus `DEMO_PASSWORD`, Standard `password`), Serien mit Staffeln, Episoden und Charakteren, Artikel aller Typen in allen Status sowie eine Archivseite. Niemals in Produktion verwenden.

`ddev artisan migrate:fresh --seed` setzt die lokale Datenbank komplett neu auf.

## Rollen

| Rolle | Darf |
|---|---|
| `redakteur` | Inhalte anlegen, eigene Entwürfe und eigene Einreichungen bearbeiten, zur Prüfung einreichen |
| `chefredaktion` | zusätzlich: prüfen/ablehnen, veröffentlichen, planen, Planung zurücknehmen, archivieren, Stammdaten, Weiterleitungen und Kommentare verwalten |
| `admin` | wie Chefredaktion (plus technische Verwaltung) |

Statuswechsel laufen immer über den `PublicationWorkflow` und werden im Activity Log protokolliert.

## Wichtige Befehle

```sh
ddev artisan stvc:team-member redakteur@example.org "Vorname Nachname" --role=redakteur   # Teammitglied anlegen (Link zum Setzen des Passworts per Mail)
ddev artisan stvc:publish-scheduled   # geplante Inhalte veröffentlichen, deren Zeit gekommen ist
ddev artisan queue:work               # Queue-Worker (Bildvarianten, Suchindex, Mails)
```

Bildvarianten (`thumb`, `card`, `hero` als WebP) entstehen nur über die Queue. Ohne laufenden Worker fehlen sie, und das Backend zeigt keine Vorschaubilder. Fehlende Varianten nachträglich erzeugen: `ddev artisan media-library:regenerate --only-missing` und danach den Worker laufen lassen (z. B. `ddev artisan queue:work --stop-when-empty`).

`stvc:publish-scheduled` läuft über den Laravel-Scheduler; in Produktion muss dafür jede Minute `php artisan schedule:run` per Cron aufgerufen werden. Befehle zur Suche siehe unten (`scout:sync-index-settings`, `scout:import`).

## Qualitätsprüfungen

```sh
ddev composer lint      # Formatierung prüfen (Pint)
ddev composer analyse   # statische Analyse (Larastan, Stufe 6, ohne Baseline)
ddev composer test      # Unit- und Feature-Tests (Pest)
ddev composer test:browser  # Browser-Tests: baut die Assets und prüft jede Seite hell und dunkel auf Barrierefreiheit (axe) und JavaScript-Fehler
ddev composer check     # alles nacheinander, bricht beim ersten Fehler ab
```

Browser-Tests liegen unter `tests/Browser`; der Helfer `assertAccessible('/pfad')` (in `tests/Pest.php`) besucht eine Seite im hellen und im dunklen Farbschema und schlägt bei JavaScript-Fehlern oder kritischen bzw. schwerwiegenden Barrierefreiheitsproblemen (inkl. Farbkontrast) fehl.

Die CI (GitHub Actions) führt bei jedem Pull Request die Jobs `lint`, `analyse`, `test`, `audit` (`composer audit`, `npm audit`), `build` (Frontend-Build) und `browser` aus. Schlägt ein Browser-Test fehl, lädt der Job `browser` die Screenshots aus `tests/Browser/Screenshots` als Artefakt `browser-screenshots` hoch. `main` nimmt nur Pull Requests mit grünen Prüfungen an.

Diese Regel ist ein GitHub-Ruleset, dessen Definition in `.github/rulesets/main.json` liegt. Nach Änderungen an der Datei neu anwenden (ID über `gh api repos/srueegger/stvc.de/rulesets`):

```sh
gh api -X PUT repos/srueegger/stvc.de/rulesets/<id> --input .github/rulesets/main.json
```

Werden CI-Jobs umbenannt, müssen die Namen in `required_status_checks` mitgeändert werden, sonst lässt sich kein Pull Request mehr mergen.

Der Job `audit` kann ohne Codeänderung rot werden, sobald eine neue Sicherheitsmeldung oder ein aufgegebenes Paket bekannt wird. Dann im selben Pull Request das Paket aktualisieren oder ersetzen. Gibt es noch keine Lösung, die Meldung bewusst und mit Begründung in `composer.json` unter `config.audit.ignore` eintragen (bei npm über `overrides` auf eine sichere Version zwingen); der Audit prüft den Stand des Pull Requests, eine Ausnahme dort macht den Weg also wieder frei.

## Frontend

Die öffentliche Seite wird serverseitig mit Blade gerendert (Controller unter `App\Http\Controllers\Site`, Livewire nur für Magazin-Filter und Suche). Alle Inhaltsadressen kommen aus `App\Routing\ContentUrl`; ob ein Inhalt öffentlich ist, entscheidet `App\Routing\ContentResolver::isPublic()`.

| Seitentyp | Pfad |
|-----------|------|
| Startseite | `/` |
| Serien, Serie, Staffel, Episode, Film | `/serien`, `/serien/{serie}`, `/serien/{serie}/staffel-{n}`, `/serien/{serie}/staffel-{n}/{episode}`, `/serien/{serie}/{film}` |
| Charaktere, Galerie einer Serie | `/serien/{serie}/charaktere`, `/serien/{serie}/charaktere/{charakter}`, `/serien/{serie}/galerie` |
| Magazin (Liste mit Filtern), Rubrik, Artikel | `/magazin`, `/magazin/{news\|kolumnen\|rezensionen\|specials}`, `/magazin/{rubrik}/{jahr}/{slug}` |
| Archiv, Bereich, Archivseite | `/archiv`, `/archiv/{bereich}`, `/archiv/{bereich}/{seite}` |
| Team, Autor | `/team`, `/autoren/{autor}` |
| Suche | `/suche?q=…` |
| Seiten der Redaktion (Impressum usw.) | `/{slug}` |
| SEO | `/sitemap.xml`, `/robots.txt` |

Unveröffentlichtes liefert 404. Alte Adressen werden beim 404 über die gespeicherten Weiterleitungen (`redirects`) und die Rückfallkette in `App\Routing\RedirectResolver` aufgelöst; echte Altpfade (Endung aus `RedirectResolver::LEGACY_EXTENSIONS` wie `.php` oder `.stvc`, oder erstes Segment aus `redirects.legacy_folders` in `config/stvc.php`) enden nie auf 404, sondern per 302 auf den nächsten gespeicherten Elternpfad, die Übersicht des Altordners oder die Startseite. Alle anderen unbekannten Pfade (z. B. `/gibt-es-nicht`) liefern die 404-Seite; Ausnahme sind unveröffentlichte Seiten wie `/impressum`, die per 302 auf die Startseite gehen.

**Linkprüfung:** `stvc:check-redirects` schickt jede gespeicherte Weiterleitung als GET durch den HTTP-Kernel, folgt bis zu fünf internen Weiterleitungen und zählt die Endstatus (`200`, `3xx extern`, `404`, `5xx`, `andere`). Treffer werden dabei nicht gezählt. Der Bericht (Zählung und alle Pfade, die nicht auf 200 enden, mit Kette) landet als JSON in `storage/app/redirect-check.json`; Exit-Code 1 bei mindestens einem 404 oder 5xx. Nach jedem Import und vor dem Livegang ausführen:

```sh
ddev artisan stvc:check-redirects               # alle Weiterleitungen (rund 16'750, einige Minuten)
ddev artisan stvc:check-redirects --limit=200 --report=storage/app/stichprobe.json
```

**Browser-Tests:** Jeder Seitentyp hat einen Test unter `tests/Browser` mit `assertAccessible()` (hell und dunkel, axe, JavaScript-Fehler); `ddev composer test:browser` baut dafür die Assets. Im Deploy muss `npm ci && npm run build` laufen, sonst fehlen CSS und JavaScript.

## Daten aus dem Altsystem

Das Verzeichnis `DATEN/` (Altdaten) darf **niemals** committet werden.

### Altdaten laden

Der Import (`stvc:import`) liest die alte Website-Datenbank über die Verbindung `legacy`, die alte Community-Datenbank (Mitglieder) über die Verbindung `legacy_community` und die alten Dateien aus einem `public_html`-Verzeichnis.

1. Das Backup ausserhalb von Git entpacken, z. B. unter `DATEN/legacy/` (von Git ignoriert, im ddev-Container als `/var/www/html/DATEN/legacy/...` erreichbar).
2. Die alten Datenbanken laden:

   ```sh
   ddev import-db --database=legacy_stvcwebsite --file=<pfad>/mysql/stvcwebsite.sql
   ddev import-db --database=legacy_stvc --file=<pfad>/mysql/stvc.sql
   ```

3. In `.env` setzen: `LEGACY_DB_DATABASE=legacy_stvcwebsite` (Standard), `LEGACY_COMMUNITY_DB_DATABASE=legacy_stvc` (Standard, `LEGACY_COMMUNITY_DB_PREFIX` leer lassen) und `STVC_LEGACY_PUBLIC_HTML` auf das entpackte `homedir/public_html` (absoluter Pfad, im Container erreichbar, z. B. `/var/www/html/DATEN/legacy/homedir/public_html`).

   In den Tests liegen die Community-Alttabellen mit dem Präfix `legacy_stvc_` in der Test-Datenbank (`phpunit.xml`), weil `users` sonst mit der eigenen Tabelle kollidiert.

Der Mitglieder-Import (`members`) legt Altkonten ohne Passwort und ohne bestätigte E-Mail-Adresse an (`is_legacy`, nicht zurückgeholt). Avatare kommen aus `community/graphics/usergraphics/` unter `STVC_LEGACY_PUBLIC_HTML`. Gelöschte Mitglieder (`users_geloescht`) werden übersprungen. Gehört ein Altnickname einem bestehenden Team-Konto mit derselben E-Mail-Adresse, wird das Altkonto mit dem Team-Konto zusammengeführt (Profil, Altwerte, Avatar; Passwort und Rollen bleiben), sonst wird es übersprungen. `stvc:team-member` lehnt den Nickname eines nicht zurückgeholten Altkontos ab: Konto zurückholen und Rolle im Backend vergeben; zurückgeholte Konten überschreibt der Import nie. Altrollen (Administration, Forenmoderation) landen nur in `pending_roles`.

### Import ausführen

Der Import läuft auf einer Datenbank **ohne Demodaten**: der `DemoSeeder` (läuft bei `db:seed` mit `APP_ENV=local`) legt Serien an, die echte Serien doppeln (z. B. `farscape-2`). Deshalb nicht `migrate:fresh --seed`, sondern nur Rollen und Struktur seeden:

```sh
ddev artisan migrate:fresh
ddev artisan queue:clear redis --queue=default   # Aufträge früherer Läufe verweisen auf gelöschte Datensätze
ddev artisan db:seed --class=RoleSeeder
ddev artisan db:seed --class=StructureSeeder
ddev artisan stvc:import --report=storage/logs/import.json   # alle Typen; einzelne: stvc:import authors series ...
ddev artisan queue:work --stop-when-empty                    # Bildvarianten erzeugen (rund 8'300 Aufträge)
ddev artisan stvc:team-member <e-mail> "<Name>" --role=admin  # migrate:fresh löscht auch alle Konten
```

`migrate:fresh` leert die Queue nicht: Aufträge aus früheren Läufen bleiben in Redis liegen. Ein erneuter Import auf bestehender Datenbank legt dagegen keine neuen Bildaufträge an (bestehende Bilder werden übersprungen).

Wer einzelne Typen mit Bodys importiert (`episodes`, `articles`, `reviews`, `archive`, `files`), bekommt `media` und `redirects` automatisch dazu (Konsolenhinweis), denn diese Importer setzen die Bodys zurück und erst `media` und `redirects` betten Bilder ein und schreiben Links um. `stvc:import articles` läuft also als `articles media redirects`.

Der Bericht (JSON) enthält Zähler, Skip-Gründe, Kennzahlen (z. B. umgeschriebene Links), alle Warnungen einzeln und eine nach Ursache gruppierte Übersicht; die Konsole zeigt die zehn häufigsten Warnungsgruppen.

**Achtung, Migrationssemantik:** `stvc:import` überschreibt Inhalte und Status der importierten Datensätze mit dem Stand der Altdaten (Texte, Titel, Veröffentlichungsstatus, Bodys samt eingebetteten Bildern und umgeschriebenen Links). Sobald die Redaktion im Backend arbeitet, darf der Import **nicht mehr vollständig** laufen, sonst gehen Änderungen verloren. Danach höchstens gezielt einzelne Typen (`stvc:import <typ>`, bei Body-Typen samt `media` und `redirects`, s. o.), und nur bewusst, wenn klar ist, welche Datensätze dabei überschrieben werden. Ein zweiter Volllauf direkt nach dem ersten legt nichts neu an, setzt aber Bodys zurück und bettet Bilder und Links erneut ein (Zähler „aktualisiert“, Endstand identisch).

Dienste: MariaDB 11.4, Redis (Queue/Cache/Sessions, siehe „Redis“), Meilisearch (`http://meilisearch:7700`).

## Community: Mitglieder

Mitgliederliste und Profile unter `/mitglieder`, Konto unter `/konto` (Profil, Einstellungen, Konto löschen), Registrieren, Anmelden und Konto zurückholen unter `/registrieren`, `/anmelden` und `/konto-zurueckholen`. Mails (Bestätigung, Zurückholen, Einladung, E-Mail-Wechsel) und Avatar-Varianten laufen über die Queue: ohne Worker gehen sie nicht raus. Lokal landen alle Mails in Mailpit (`ddev mailpit`, `MAIL_HOST=127.0.0.1`, `MAIL_PORT=1025`).

### Altdaten laden

Die alte Community-Datenbank liegt in `legacy_stvc` (Verbindung `legacy_community`), siehe „Altdaten laden“ oben:

```sh
ddev import-db --database=legacy_stvc --file=DATEN/legacy/mysql/stvc.sql   # unkomprimiertes SQL, ohne USE-Anweisung
# .env: LEGACY_COMMUNITY_DB_DATABASE=legacy_stvc, STVC_LEGACY_PUBLIC_HTML=/var/www/html/DATEN/legacy/homedir/public_html
```

### Import

Auf einer bestehenden Datenbank (Inhalte und Konten bleiben, kein `migrate:fresh`):

```sh
ddev artisan migrate --force
ddev artisan stvc:import members awards --report=storage/logs/import-members.json
ddev artisan queue:work --stop-when-empty   # Avatar-Varianten
```

Ein zweiter Lauf ändert nichts (Stand Abnahme: 1'947 Altkonten, 56 Awards). Zurückgeholte und anonymisierte Konten überschreibt der Import nie. Die Regeln (Gelöschte, Kollisionen, Zusammenführen mit Team-Konten) stehen oben unter „Altdaten laden“; Zahlen der Abnahme in `docs/superpowers/notes/2026-12-12-phase2a-uebergaben.md`.

### Einladungsversand

`ddev artisan stvc:invite-legacy-members [--since-login-year=2010] [--limit=100] [--dry-run]` lädt nicht zurückgeholte, nicht anonymisierte Altkonten mit E-Mail-Adresse einmalig per Mail ein (Link zum Zurückholen, 7 Tage gültig; Text: `resources/views/mail/legacy-invitation.blade.php`). Der echte Versand ist gesperrt, bis in `.env` `STVC_INVITATIONS_ENABLED=true` steht (`config('stvc.community.invitations_enabled')`); ohne den Schalter bricht der Befehl mit Exit-Code 1 ab. `--dry-run` zählt nur. `--test=<adresse>` schickt eine Einladung mit Beispiel-Nickname und einem nicht einlösbaren Platzhalter-Link an diese Adresse, unabhängig vom Schalter, ohne Token und ohne Protokoll. Pro Lauf gehen höchstens `--limit` Mails über die Queue (Queue-Worker nötig); jede Einladung steht in `member_invitations`, ein weiterer Lauf schreibt niemanden doppelt an. Die Ausgabe nennt nur Zahlen.

Ablauf vor dem Livegang: zuerst `--dry-run` (zählt nur), dann `--test=<eigene adresse>` und den Text lesen, dann `STVC_INVITATIONS_ENABLED=true` setzen und in Tranchen (`--limit`) mit laufendem Queue-Worker versenden.

### Freigabe alter Rollen

Altrollen (Administration, Forenmoderation) übernimmt der Import nur als Vormerkung (`pending_roles`), nie als Rolle. Hat das Mitglied sein Konto zurückgeholt, zeigt das Backend unter „Mitglieder“ die Aktion „Vorgemerkte Rollen bestätigen“ (nur Admins); erst dann bekommt das Konto die Rollen. Rollen lassen sich dort auch direkt vergeben; den letzten Admin und das eigene Konto schützt das Backend.

## Community: Forum

Forum unter `/forum` (Übersicht, Foren `/forum/{slug}`, Themen `/forum/thema/{id}-{slug}`, Beitrags-Permalinks `/forum/beitrag/{id}`, Suche `/forum/suche`, Abos `/forum/abos`, Meldeliste `/forum/moderation/meldungen`). Alte Adressen (`/community/forum/forumid-N.stvc`, `themaid-N(-seite-M).stvc`, `beitragid-N.stvc`) leiten mit 301 auf die neuen um; unbekannte oder nicht öffentliche Ziele mit 302 auf `/forum`. Antwort-Mails an Abonnenten und das Nachführen des Suchindex laufen über die Queue: ohne Worker gehen sie nicht raus (lokal in Mailpit).

### Altdaten laden

Die alte Forendatenbank liegt in `legacy_stvcforum` (Verbindung `legacy_forum`); die Mitglieder müssen vorher importiert sein (Autoren werden über den Nickname zugeordnet):

```sh
ddev import-db --database=legacy_stvcforum --file=DATEN/legacy/mysql/stvcforum.sql   # unkomprimiertes SQL, ohne USE-Anweisung
# .env: LEGACY_FORUM_DB_DATABASE=legacy_stvcforum (Standard), LEGACY_FORUM_DB_PREFIX leer
```

Die alten Umfragen (Importer `polls`) liegen in `legacy_stvcumfragen` (Verbindung `legacy_polls`); Freunde, Bewertungen und Punktestatistiken stammen aus der Community-Datenbank:

```sh
ddev import-db --database=legacy_stvcumfragen --file=DATEN/legacy/mysql/stvcumfragen.sql
# .env: LEGACY_POLLS_DB_DATABASE=legacy_stvcumfragen (Standard), LEGACY_POLLS_DB_PREFIX leer
```

### Import

Auf einer bestehenden Datenbank (kein `migrate:fresh`):

```sh
ddev artisan migrate --force
ddev artisan stvc:import forum_structure forum_threads forum_posts forum_subscriptions warnings --report=storage/logs/import-forum.json
```

Die Typen laufen immer in dieser Reihenfolge. Ohne `--no-reindex` baut der Befehl am Ende den Suchindex der Beiträge neu auf (`scout:import`). Ein zweiter Lauf ändert nichts (Stand Abnahme: 9 Kategorien, 45 Foren, 2'886 Themen, 383'053 Beiträge, 1'406 Abos, 48 Verwarnungen; Laufzeit lokal rund 20 Sekunden, Zahlen in `docs/superpowers/notes/2026-12-13-phase2b-uebergaben.md`). Was im neuen System geändert wurde (`locally_modified_at` gesetzt oder soft-gelöscht), überschreibt der Import nie. Die Beitragstexte wandelt `App\Forum\Legacy\LegacyPostConverter` aus dem Altformat in gefiltertes HTML um; ändert sich die Ausgabe, wird `LegacyPostConverter::VERSION` erhöht und der nächste Import wandelt alle unveränderten Altbeiträge neu um. Abos übernimmt der Import je Mitglied nur einmal (`users.forum_legacy_subscriptions_imported_at`), damit im neuen System gekündigte Abos nicht wiederkommen.

### Import Punkte, Freunde, Bewertungen und Umfragen (2c)

Voraussetzung: Mitglieder (`members awards`, nach der Migration der Punkte-Spalten erneut, damit die Aktivitätsquote mit Nachkommastellen ankommt) und das Forum sind importiert, die Umfragen-Datenbank ist geladen (siehe oben).

```sh
ddev artisan migrate --force
ddev artisan stvc:import members --no-reindex            # nur nötig, wenn 2a vor der Migration importiert wurde: aktualisiert die Aktivitätsquote
ddev artisan stvc:import friendships ratings point_statistics polls --no-reindex --report=storage/logs/import-2c.json
ddev artisan stvc:points-recalculate --dry-run           # Startstand gegen die Altwerte prüfen (CSV unter storage/app/points-report.csv, nicht ins Repo)
ddev artisan stvc:points-recalculate                     # Startstand schreiben
ddev artisan stvc:points-daily                           # Tagesjob einmal von Hand
```

Freundschaften, Bewertungen und Punktestatistiken legt der Import nur an, er überschreibt nie, was im neuen System geändert oder gelöscht wurde. Ein zweiter Lauf ändert nichts. Der Neuberechnungsbefehl schreibt für nicht zurückgeholte Altkonten die Altwerte (Charakterpunkte, Rang) und rechnet erst zurückgeholte Konten neu. Zahlen der Abnahme und Abweichungen: `docs/superpowers/notes/2026-12-14-phase2c-uebergaben.md`.

**Scheduler:** `stvc:points-daily` (Vorperioden abschmelzen, Woche/Monat/Jahr wechseln, Verwarnungen nach 91 Tagen verfallen lassen, Ränge neu berechnen) ist in `routes/console.php` täglich um 00:05 Uhr (Zeitzone der App) eingetragen und läuft über denselben Cron-Eintrag `php artisan schedule:run` wie `stvc:publish-scheduled`.

### Suche indexieren

Beiträge sind über Scout in Meilisearch indexiert (Index `forum_posts`, nur Text, Titel, Forum, Thema und Datum; die Suche prüft jeden Treffer erneut gegen Rechte und Sichtbarkeit):

```sh
ddev artisan scout:sync-index-settings
ddev artisan scout:import "App\Models\ForumPost"   # lokal rund 20 Sekunden für 383'053 Beiträge
```

### Moderation und Rechte

- **Sichtbarkeit pro Forum** (`forums.access`): `all` (auch Gäste), `moderators` (Moderatoren dieses Forums, globale Moderatoren, Admins) oder `admins`. Schreiben (Thema, Antwort, Melden, Abo) dürfen nur bestätigte Mitglieder (`isVerifiedMember()`); geschlossene Themen nur noch Moderatoren.
- **Moderatoren:** Rolle `moderator` moderiert alle Foren, die das Konto sieht; Forenmoderatoren werden im Backend am Forum zugewiesen; `admin` sieht und moderiert alles.
- **Aktionen im Thema** (Menü der Moderation): schliessen und öffnen, anpinnen, umbenennen, verschieben, mit anderem Thema zusammenfügen (das alte Thema leitet weiter), löschen; je Beitrag ausblenden, bearbeiten, löschen, verwarnen, mehrere eigene Beiträge eines Mitglieds zusammenfügen. Alle Aktionen landen im Protokoll (`activity_log`, Log `forum`).
- **Meldungen** sammelt `/forum/moderation/meldungen`; Verwarnungen eines Mitglieds stehen im Backend unter „Mitglieder“.
- **Struktur** (Kategorien, Foren, Reihenfolge, Zugriff, Punkte pro Beitrag) pflegen Admins im Backend.

## Suche (Meilisearch / Scout)

Veröffentlichte Episoden, Artikel, Archivseiten und Charaktere werden über Laravel Scout in Meilisearch indexiert (Entwürfe nie). Der Index-Präfix kommt aus `SCOUT_PREFIX`.

```sh
ddev artisan scout:sync-index-settings   # Filter-/Sortier-Attribute setzen (einmalig und nach Änderungen in config/scout.php)
ddev artisan scout:import "App\Models\Article"   # je Modell: Episode, Article, ArchivePage, Character
```

Die öffentliche Suche (`/suche`, Livewire-Komponente `SiteSearch`) fragt Episoden, Magazin, Charaktere und Archiv ab und gruppiert die Treffer nach Typ. Sie sucht nur nach dem Begriff (Mindestlänge und Treffer je Gruppe in `config/stvc.php` unter `search`) und prüft jeden Treffer erneut gegen die Datenbank: Unveröffentlichtes erscheint auch bei veraltetem Index nie. **Nach jedem Deploy, der `config/scout.php` ändert, `scout:sync-index-settings` ausführen**, bei einem leeren oder neuen Index zusätzlich `scout:import` je Modell.

Statuswechsel über den Workflow (inkl. `stvc:publish-scheduled`) aktualisieren den Index automatisch, nach dem Commit der Transaktion. In Produktion läuft das über die Queue (`SCOUT_QUEUE=true`, Redis): dort muss ein Queue-Worker laufen, sonst werden Änderungen nicht indexiert.

## Redis

Nur Redis, kein Memcached. Eine Redis-Instanz, getrennte Datenbanken:

| DB | Verbindung (`config/database.php`) | Inhalt | Env |
|----|------------------------------------|--------|-----|
| 0 | `default` | Queue (Bildvarianten, Suchindex) | `REDIS_DB` |
| 1 | `cache` | Cache (`CACHE_STORE=redis`), u. a. Seiten-Cache | `REDIS_CACHE_DB` |
| 2 | `session` | Sessions (`SESSION_DRIVER=redis`, `SESSION_CONNECTION=session`) | `REDIS_SESSION_DB` |

`php artisan cache:clear` leert nur DB 1: Queue-Aufträge und Sessions bleiben erhalten (niemand wird abgemeldet).

**Seiten-Cache** (`App\Support\SiteCache`): Daten, die für alle Besucher gleich sind (Startseiten-Blöcke, Serienübersicht, Footer-Seiten, Magazin-Filter, `sitemap.xml`), liegen unter `site:v{Version}:…` mit einer Lebensdauer von `STVC_CACHE_TTL` Sekunden (Standard 600, `config('stvc.cache.ttl')`). Jedes Speichern, Löschen oder Wiederherstellen von Inhalten (Artikel, Episoden, Staffeln, Serien, Charaktere, Archiv, Seiten, Autoren, Tags, Universen, Fokus-Reihen) und ihrer Medien erhöht die Inhaltsversion `site:version`: Änderungen sind sofort sichtbar. `stvc:import` und `stvc:publish-scheduled` erhöhen sie einmal am Ende des Laufs. Direkte Datenbank-Änderungen ohne Eloquent-Ereignisse (SQL, Massen-`update()`) werden nicht erkannt: danach `ddev artisan cache:clear` oder `ddev artisan tinker --execute 'App\Support\SiteCache::flush();'`.

Hosting-Anforderungen (Version, Persistenz, Speicherverhalten): `docs/superpowers/notes/2026-12-02-hosting-redis.md`.
