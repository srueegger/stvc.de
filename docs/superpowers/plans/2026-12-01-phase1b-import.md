# Phase 1b: Import der Altdaten – Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Ein wiederholbarer, idempotenter Import (`stvc:import`), der Serien, Episoden, Quoten, Charaktere, Autoren, Magazin-Artikel, Archivseiten, Kommentare, Medien und Weiterleitungen aus dem alten STVC in das Modell aus Plan 1a überträgt und einen Import-Bericht schreibt.

**Architecture:** Die alten Dumps werden in eine eigene MariaDB-Datenbank geladen und über eine lesende Verbindung `legacy` gelesen; Dateien (Medien, hardcodierte Seiten) kommen aus einem konfigurierten `public_html`-Pfad. Pro Inhaltstyp ein Importer-Klasse unter `app/Import/Importers`, alle mit gemeinsamer Basisklasse, Dekodierer (`LegacyText`) und Bericht (`ImportReport`). Jeder Datensatz wird über `HasLegacyId` (Plan 1a) gefunden oder neu angelegt – zweiter Lauf = keine Duplikate. Neue öffentliche URLs werden zentral in `App\Routing\ContentUrl` definiert; Plan 1c baut die Routen dazu passend.

**Tech Stack:** Laravel 13, Pest 4, MariaDB 11.4 (ddev), spatie/laravel-medialibrary, PHP DOM (`Dom\HTMLDocument`) für Alt-HTML.

**Spec:** `docs/superpowers/specs/2026-12-01-stvc-relaunch-phase1-design.md` (§3, §5.5, §5.6, §5.8) · Übergaben aus 1a: `docs/superpowers/notes/2026-12-01-phase1a-uebergaben.md`

## Global Constraints

- **Nur über Eloquent schreiben** (kein `DB::table()->insert/upsert` für App-Tabellen) – HTML-Cast, Slugs, Legacy-Bereinigung und Suchindex hängen an Model-Events.
- **Veröffentlichungsfelder** (`status`, `published_at`, `submitted_at`, `reviewed_by`, `created_by`) per `forceFill` setzen, **vor** dem ersten `save()` – sonst stimmt `slug_year` nicht.
- **Idempotenz:** Jeder importierte Datensatz bekommt `assignLegacyId($source, $id)`; Quelle = `'<datenbank>.<tabelle>'` bzw. `'file:<relativer pfad>'`. Zweiter Lauf aktualisiert statt dupliziert. Soft-gelöschte Kommentare werden **nicht** wiederhergestellt oder neu angelegt.
- **Keine personenbezogenen Altdaten** übernehmen: keine E-Mail-Adressen, IPs, Passwörter, Telefonnummern (Spec §4, §5.8). Autoren nur mit Namen.
- **Textdekodierung** genau so: `rawurldecode` (nicht `urldecode`, `+` bleibt) → Windows-1252 → UTF-8 → `html_entity_decode(ENT_QUOTES | ENT_HTML401)`. Rich-Text danach Absätze/Zeilenumbrüche in HTML, Bereinigung erledigt der `SanitizedHtml`-Cast.
- **Pfade nie fest im Code:** Legacy-DB über Verbindung `legacy` (`LEGACY_DB_*`), Dateien über `config('stvc.legacy.public_html')` (`STVC_LEGACY_PUBLIC_HTML`). `DATEN/` bleibt ausserhalb von Git.
- Importierte Kommentare: `is_imported = true`, nicht öffentlich (Plan 1a, `Comment::visible()`).
- Weiterleitungen: `status_code` nur 301 oder 302, `from_path` immer über den `Redirect`-Mutator (normalisiert).
- Commit-Messages ohne jeden Hinweis auf KI/Claude, kein Co-Authored-By.

## Review Focus

1. **Doppelter Lauf:** `stvc:import` zweimal hintereinander → identische Anzahl Datensätze, Medien und Weiterleitungen; geänderte Alttexte werden aktualisiert. Test in Task 3 (Basisklasse) und pro Importer.
2. **Sonderzeichen:** `%80` (€), `%FC`, `&uuml;`, `&quot;` und als Entities gespeichertes HTML (`&lt;a href=…&gt;`) kommen korrekt an; keine `%xx`- oder `&xxx;`-Reste. Test in Task 2.
3. **Fehlende/kaputte Altdaten:** Episode ohne Review, Artikel mit `erstellungsdatum = 0`, fehlende Bilddatei, Kommentar zu gelöschtem Artikel → Datensatz wird trotzdem bzw. ohne die fehlende Komponente importiert, Warnung im Bericht, kein Abbruch. Tests in Task 4, 7, 9, 10.
4. **Unveröffentlichte Altinhalte** (`aktiv = 0`) landen als Entwurf, nie veröffentlicht. Test in Task 4 und 7.
5. **Weiterleitungen alter URLs** in allen Formen (`.php`/`.stvc`, Gross/Klein, Query-Reihenfolge) treffen das neue Ziel; nicht zuordenbare Alt-URLs bekommen eine Übersichtsseite statt 404. Test in Task 11.

---

## Datenquellen (Referenz für alle Tasks)

Alt-Datenbank `stvcwebsite` (nach dem Laden: Verbindung `legacy`). Texte URL-kodiert, Zeitstempel Unix (0 = unbekannt).

| Quelle | Inhalt | Ziel |
|---|---|---|
| `serien` (7) | Serien | `Series` |
| `episoden` (806) | serien_id, staffelnummer, episodennummer, titel, kurzinhalt, erstausstrahlung_deutsch/us (`TT.MM.JJJJ`) | `Season`, `Episode` |
| `rubriken` | Zuordnung rubriken_id → serien_id, ordnername, dateinamepraefix, bereiche_id | Lookup |
| `rubriken_unterteilungen` | Unterkategorien je Rubrik | Tags bzw. Typ-Zuordnung |
| `struktur_3` (795) | Episoden-Review; `episodennummer` = laufende Nummer innerhalb der Serie (Reihenfolge `episoden.id`) | `Episode` (content, critique, verdict, rating, director, story_by, written_by, guest_stars, original_title) |
| `struktur_8` / `struktur_9` | Quoten DE / US je Rubrik + episodennummer | `EpisodeViewership` |
| `struktur_15` (248) | Episodenbilder je episodennummer | Episode-Galerie |
| `struktur_7` (17) | Charaktere (Rubrik 20 = VOY, 28 = ENT) | `Character` |
| `struktur_19`, `struktur_20`, `struktur_21` | Crew-Bilder, Wallpapers, Schiffsbilder | Serien-Galerie |
| `redakteure` (78) | vorname, nachname | `Author` |
| `struktur_17` (2729) | News; Dateiindex = `erstellungsdatum` | `Article` |
| `struktur_5` | Focuses (Rubrik 5), Kolumnen-Special (4), Spiele-Previews (11), Technikcenter (12), Infos & Facts (20) | `Article` (focus) bzw. `ArchivePage` (Technikcenter) |
| `struktur_6` + `artikelserien` | Focusserien | `Article` (focus) + `ArticleSeries` |
| `struktur_2`, `struktur_4`, `struktur_13` | Buch-, Film-, Spielrezensionen | `Article` (review) + `ReviewSubject` |
| `struktur_11` (20) | Kochrezepte | `ArchivePage` (Kochrezepte) |
| `artikelkommentare` (2819), `mediakommentare` (874) | Kommentare (rubriken_id + artikelindex) | `Comment` |
| Dateien `technikcenter/*.php`, `dossiers/jahresrueckblicke/**`, `intern/*.php`, `serienguide/*/infos/*.php`, `dossiers/newsletterarchiv/*.html` | hardcodierte Seiten | `ArchivePage` |
| Dateien `media/<bereich>/<rubrik>/<praefix>_<index>_titel.jpg` bzw. `_<n>.jpg` | Titelbild bzw. Galerie (Ordner `vorschaubilder/` = Thumbnails, nur als Fallback) | Medien |

Nicht übernommen: `struktur_1`, `10`, `12`, `14` (Promo-Videos), `16`, `18` (TV-Guide), `suchen`, `newsspecials`, `letzteupdates`, alle Community-Datenbanken (Phase 2).

---

### Task 1: Legacy-Verbindung, Konfiguration und Test-Fixtures

**Files:**
- Modify: `config/database.php` (Verbindung `legacy`), `config/stvc.php`, `.env.example`, `phpunit.xml`, `README.md`
- Create: `config/stvc-import.php`, `tests/Fixtures/Legacy/schema.sql`, `tests/Support/LegacyFixtures.php`
- Test: `tests/Feature/Import/LegacyConnectionTest.php`

**Interfaces:**
- Produces:
  - DB-Verbindung `legacy` (MariaDB, `LEGACY_DB_DATABASE` Default `legacy_stvcwebsite`, sonst wie `mariadb`), nur lesend benutzt.
  - `config('stvc.legacy.public_html')` ← `STVC_LEGACY_PUBLIC_HTML` (absoluter Pfad, Default `null`).
  - `config/stvc-import.php` – Abbildung der Altwelt auf Daten (keine Logik):
    - `series`: legacy `serien.id` → `['universe' => 'star-trek'|'weitere-sci-fi', 'short_title' => 'VOY', 'type' => 'series'|'film_series', 'sort' => int, 'year_start' => int, 'year_end' => ?int]` für ids 1–7 (1 VOY, 2 TOS, 3 TNG, 4 DS9, 5 ENT, 6 Farscape → weitere-sci-fi, 7 Filme → film_series).
    - `rubric_series`: rubriken_id → serien_id für 20, 21, 24, 25, 26, 27, 46, 47 (→1), 28, 29, 32, 48, 49, 55 (→5), 43 (→3), 45 (→2), 52 (→6), 54 (→4), 57 (→7).
    - `news_subdivisions`: unterteilung_id → `['type' => 'news'|'focus'|'special', 'tag' => ?string]` (181 Kolumne → focus, 183 Special → special, übrige → news mit Tag = Titel der Unterteilung).
    - `subdivision_series`: Titel der Unterteilung → Serien-legacy-id (z. B. „Voyager“ → 1, „Deep Space Nine“ → 4) für Serienbezug von Artikeln.
    - `archive_sections`: Schlüssel → Slug der `ArchiveSection` (`technikcenter`, `jahresrueckblicke`, `kochrezepte`, `stvc-geschichte`, `newsletter-archiv`); fehlende Sections legt der Import per `firstOrCreate` an.
  - Test-Helfer `Tests\Support\LegacyFixtures` (Trait): `loadLegacySchema(): void` erstellt die Alttabellen aus `tests/Fixtures/Legacy/schema.sql` auf der Verbindung `legacy`; `legacyRow(string $table, array $values): int` fügt eine Zeile ein und **URL-kodiert alle String-Werte** (`rawurlencode` nach Windows-1252), damit Tests mit Klartext geschrieben werden können. In Tests zeigt `legacy` auf die Test-Datenbank (`phpunit.xml`: `LEGACY_DB_DATABASE=test`); Alt- und App-Tabellennamen kollidieren nicht.
  - `tests/Fixtures/Legacy/schema.sql`: nur die Spalten, die die Importer lesen, für alle Tabellen der Referenztabelle oben (aus den Original-`CREATE TABLE` übernommen, ohne Daten).

- [ ] **Step 1: Failing Test** – `LegacyConnectionTest`: nach `loadLegacySchema()` liefert `DB::connection('legacy')->table('episoden')->count()` 0; `legacyRow('serien', ['titel' => 'Raumschiff Voyager'])` speichert `Raumschiff%20Voyager`; `config('stvc-import.series.6.universe')` ist `'weitere-sci-fi'`.
- [ ] **Step 2:** Pest → FAIL.
- [ ] **Step 3:** Implementieren. README-Abschnitt „Altdaten laden“: Backup ausserhalb von Git entpacken, `ddev import-db --database=legacy_stvcwebsite --file=<pfad>/mysql/stvcwebsite.sql`, `STVC_LEGACY_PUBLIC_HTML` auf das entpackte `homedir/public_html` setzen (Pfad muss im ddev-Container erreichbar sein, z. B. unter dem Projektordner in `DATEN/`, der von Git ignoriert ist).
- [ ] **Step 4:** Pest → PASS.
- [ ] **Step 5: Commit** – `"Legacy-Verbindung und Import-Konfiguration"`

### Task 2: Dekodierung alter Texte

**Files:**
- Create: `app/Import/Legacy/LegacyText.php`
- Test: `tests/Unit/Import/LegacyTextTest.php`

**Interfaces:**
- Produces (alle `static`, `null`/leer → `null`):
  - `LegacyText::plain(?string $raw): ?string` – Dekodierung gemäss Global Constraints, dann Tags entfernen, Whitespace normalisieren (Zeilenumbrüche bleiben als `\n`).
  - `LegacyText::html(?string $raw): ?string` – Dekodierung, dann: vorhandene Block-Tags bleiben; Text ohne Block-Tags wird an Leerzeilen in `<p>` geteilt, einfache Zeilenumbrüche → `<br>`. Keine Bereinigung hier (macht der Cast).
  - `LegacyText::timestamp(int|string|null $unix): ?CarbonImmutable` – `0`/leer → `null`, Zeitzone `config('app.timezone')`.
  - `LegacyText::germanDate(?string $value): ?CarbonImmutable` – `'21.06.1996'` → Datum; `'00.00.0000'`, leer, ungültig → `null`.
  - `LegacyText::hasResidue(string $text): bool` – `true`, wenn `%[0-9A-F]{2}` oder `&[a-zA-Z]+;`/`&#\d+;` übrig sind (für Berichtswarnungen).

- [ ] **Step 1: Failing Tests**

```php
it('decodes url encoding, windows-1252 and entities', function () {
    expect(LegacyText::plain('Der%20F%26uuml%3Brsorger%2C%20Teil%201'))->toBe('Der Fürsorger, Teil 1')
        ->and(LegacyText::plain('f%26uuml%3Br%2099%80'))->toBe('für 99€')
        ->and(LegacyText::plain('M%FCnchen'))->toBe('München')
        ->and(LegacyText::plain('C%2B%2B+Code'))->toBe('C+++Code'); // literales '+' bleibt, kein Leerzeichen
});

it('turns entity-encoded html into real html', function () {
    expect(LegacyText::html('%26lt%3Ba%20href%3D%26quot%3Bhttp%3A%2F%2Fx.de%26quot%3B%26gt%3BLink%26lt%3B%2Fa%26gt%3B'))
        ->toBe('<p><a href="http://x.de">Link</a></p>');
});

it('builds paragraphs and line breaks from plain text', function () {
    expect(LegacyText::html(rawurlencode("Erster Absatz.\nZweite Zeile.\n\nZweiter Absatz.")))
        ->toBe('<p>Erster Absatz.<br>Zweite Zeile.</p><p>Zweiter Absatz.</p>');
});

it('maps empty timestamps and dates to null', function () {
    expect(LegacyText::timestamp(0))->toBeNull()
        ->and(LegacyText::timestamp(1035490412)->toDateString())->toBe('2002-10-24')
        ->and(LegacyText::germanDate('21.06.1996')->toDateString())->toBe('1996-06-21')
        ->and(LegacyText::germanDate('00.00.0000'))->toBeNull();
});

it('detects leftover encoding', function () {
    expect(LegacyText::hasResidue('Text %26 mehr'))->toBeTrue()
        ->and(LegacyText::hasResidue('Café & Bar'))->toBeFalse();
});
```
- [ ] **Step 2:** Pest → FAIL.
- [ ] **Step 3:** Implementieren (`mb_convert_encoding($s, 'UTF-8', 'Windows-1252')` nur auf den rohen Bytes nach `rawurldecode`; Eingaben, die bereits gültiges UTF-8 mit Mehrbytezeichen sind, nicht doppelt konvertieren – per `mb_check_encoding` + Vorkommen von Bytes ≥ 0x80 entscheiden).
- [ ] **Step 4:** Pest → PASS.
- [ ] **Step 5: Commit** – `"Dekodierung alter Texte"`

### Task 3: Import-Gerüst, Bericht und Befehl

**Files:**
- Create: `app/Import/ImportReport.php`, `app/Import/Importers/Importer.php` (abstrakt), `app/Import/ImporterRegistry.php`, `app/Console/Commands/ImportLegacy.php`
- Test: `tests/Feature/Import/ImportCommandTest.php`

**Interfaces:**
- Produces:
  - `ImportReport`: `created(string $type)`, `updated(string $type)`, `skipped(string $type, string $reason)`, `warn(string $type, string $legacyRef, string $message)`, `error(string $type, string $legacyRef, \Throwable $e)`, `counts(): array<string, array{created:int, updated:int, skipped:int, warnings:int, errors:int}>`, `writeTo(string $path): void` (JSON mit Zählern und allen Warnungen/Fehlern).
  - Abstrakt `Importer`: `abstract public function key(): string` (z. B. `'series'`), `abstract public function run(ImportReport $report): void`; geschützter Helfer `protected function upsertByLegacy(string $modelClass, string $source, string|int $legacyId, callable $fill): Model` – sucht `findByLegacy`, sonst neue Instanz; ruft `$fill($model)` (setzt Attribute inkl. `forceFill` für Workflow-Felder), speichert, ruft bei Neuanlage `assignLegacyId`, zählt `created`/`updated` (`updated` nur bei `isDirty()` vor dem Speichern, sonst `skipped` mit Grund `unchanged`). Exceptions pro Datensatz werden gefangen und als `error` berichtet; der Lauf geht weiter. Soft-gelöschte Treffer (`trashed()`) werden nicht angefasst (`skipped`, Grund `deleted`).
  - `protected function legacy(): \Illuminate\Database\Connection` = `DB::connection('legacy')`.
  - `ImporterRegistry::ordered(): array<class-string<Importer>>` – feste Reihenfolge: authors, series, episodes, viewerships, characters, articles, reviews, archive, files, media, comments, redirects (Klassen aus Tasks 4–11).
  - Befehl `stvc:import {types?*} {--report=}`: ohne Argument alle in Registry-Reihenfolge, sonst nur die genannten Keys (unbekannter Key → Fehler, Exit FAILURE). Am Ende Tabelle der Zähler, Bericht nach `--report` oder `storage/logs/import-<YmdHis>.json`. Exit SUCCESS, auch wenn einzelne Datensätze Fehler hatten (diese stehen im Bericht); FAILURE nur bei Abbruch (z. B. Legacy-Verbindung nicht erreichbar). Model-Events bleiben aktiv (Slugs, Cast, Legacy-Zuordnung brauchen sie); nur die Suchindizierung wird während des Imports pro durchsuchbarem Modell mit `withoutSyncingToSearch` unterdrückt und am Ende per `scout:import` für Episode, Article, ArchivePage, Character nachgeholt.

- [ ] **Step 1: Failing Tests** – mit einem Test-Importer (anonyme Klasse, registriert über Container-Binding der Registry): zweimaliger Lauf legt genau einen Datensatz an und meldet beim zweiten Lauf `skipped`/`unchanged`; ein Datensatz, dessen `$fill` eine Exception wirft, landet als `error` im Bericht, der nächste wird trotzdem importiert; unbekannter Typ-Key → Exit FAILURE; Berichtsdatei enthält `counts`; ein soft-gelöschter Kommentar wird beim zweiten Lauf nicht wiederhergestellt (`Comment::withTrashed()->find(..)->trashed()` bleibt `true`).
- [ ] **Step 2:** Pest → FAIL.
- [ ] **Step 3:** Implementieren.
- [ ] **Step 4:** Pest → PASS.
- [ ] **Step 5: Commit** – `"Import-Gerüst mit Bericht und Befehl stvc:import"`

### Task 4: Autoren, Serien, Staffeln und Episoden

**Files:**
- Create: `app/Import/Importers/AuthorImporter.php`, `SeriesImporter.php`, `EpisodeImporter.php`, `app/Import/Legacy/LegacyRubrics.php`
- Test: `tests/Feature/Import/SeriesAndEpisodeImportTest.php`

**Interfaces:**
- Consumes: Task 1–3; Modelle `Author`, `Universe`, `Series`, `Season`, `Episode`; `PublicationStatus`.
- Produces:
  - `LegacyRubrics` (Lookup, einmal geladen): `seriesForRubric(int $rubricId): ?Series`, `episodeByNumber(Series $series, int $episodennummer): ?Episode` (laufende Nummer = `number_overall`), `authorForEditor(?int $redakteurId): ?Author`, `subdivisionTitle(int $id): ?string`.
  - `AuthorImporter` (`authors`): `redakteure` → `Author` (name = „Vorname Nachname“ dekodiert, ohne E-Mail/Passwort/Kürzel), `is_public_profile = false`. Quelle `stvcwebsite.redakteure`.
  - `SeriesImporter` (`series`): `serien` + Mapping aus `config('stvc-import.series')` → `Series` (Universum per Slug). Quelle `stvcwebsite.serien`. `is_visible = true`.
  - `EpisodeImporter` (`episodes`): pro Serie `episoden` sortiert nach `id`; `number_overall` = Position (1-basiert) innerhalb der Serie; Staffel per `firstOrCreate(series_id, number)` (bei `film_series` keine Staffel, `season_id = null`); Felder: `number_in_season` = `episodennummer`, `title`, `synopsis` = `plain(kurzinhalt)`, `aired_de`/`aired_us` = `germanDate`. Review aus `struktur_3` (über `rubric_series` + `episodennummer` = `number_overall`): `content`/`critique`/`verdict` = `html()`, `rating` = `note` (Altskala in `config('stvc-import.rating_scale')` festhalten; Werte ausserhalb 0–10 → `null` + Warnung), `original_title`, `director` = regie, `story_by` = story, `written_by` = drehbuch, `guest_stars` = plain. Workflow: `status` = Published, wenn Review-Zeile `aktiv = 1` oder keine Review-Zeile existiert (Basisdaten sind öffentlich), sonst Draft; `published_at` = `timestamp(struktur_3.erstellungsdatum)` ?? `aired_de` ?? Importzeitpunkt; `created_by = null`. Quelle `stvcwebsite.episoden` (Episode), zusätzlich `stvcwebsite.struktur_3` als zweite Legacy-ID derselben Episode.

- [ ] **Step 1: Failing Tests** (mit `LegacyFixtures`)

```php
it('imports series into the configured universes', function () {
    legacyRow('serien', ['id' => 6, 'titel' => 'Farscape']);
    runImport('series');
    expect(Series::findByLegacy('stvcwebsite.serien', 6)->universe->slug)->toBe('weitere-sci-fi');
});

it('imports episodes with seasons, review and running number', function () {
    // Fixtures: serien id 1 (VOY); episoden id 1 + 2 (serien_id 1, staffel 1, episodennummer 1 + 2,
    // erstausstrahlung_deutsch '21.06.1996' / '28.06.1996'); struktur_3 nur für episodennummer 2
    // (rubriken_id 21, kritik "Absatz eins\n\nAbsatz zwei", aktiv 1); rubriken id 21 → serien_id 1
    runImport('series', 'episodes');
    $e2 = Episode::findByLegacy('stvcwebsite.episoden', 2);
    expect($e2->number_overall)->toBe(2)
        ->and($e2->season->number)->toBe(1)
        ->and($e2->critique)->toContain('<p>')
        ->and($e2->aired_de->toDateString())->toBe('1996-06-28')
        ->and($e2->status)->toBe(PublicationStatus::Published);
});

it('keeps inactive reviews as drafts', function () { /* struktur_3.aktiv = 0 → Draft */ });
it('imports films without seasons', function () { /* serien 7 → season_id null */ });
it('is idempotent', function () { runImport('series','episodes'); runImport('series','episodes'); expect(Episode::count())->toBe(2)->and(Season::count())->toBe(1); });
it('warns about ratings outside the scale', function () { /* note 99 → rating null, report warning */ });
```
(`runImport(...$keys)` als Test-Helfer in `LegacyFixtures`: ruft `stvc:import` mit den Keys auf.)
- [ ] **Step 2:** Pest → FAIL.
- [ ] **Step 3:** Implementieren. Vorher in der echten Alt-DB die Notenskala von `struktur_3.note` prüfen (`SELECT note, COUNT(*) … GROUP BY note`) und `rating_scale` (z. B. `['min' => 1, 'max' => 6, 'invert' => true]` für Schulnoten) daraus festlegen; die Umrechnung auf 0–10 in 0.5-Schritten ist eine Funktion `LegacyRubrics::rating(?string $note): ?float` mit eigenem Unit-Test.
- [ ] **Step 4:** Pest → PASS.
- [ ] **Step 5: Commit** – `"Import von Autoren, Serien und Episoden"`

### Task 5: Quoten und Charaktere

**Files:**
- Create: `app/Import/Importers/ViewershipImporter.php`, `CharacterImporter.php`
- Test: `tests/Feature/Import/ViewershipAndCharacterImportTest.php`

**Interfaces:**
- Consumes: `LegacyRubrics` (Task 4), `EpisodeViewership`, `Market`, `Character`.
- Produces:
  - `ViewershipImporter` (`viewerships`): `struktur_8` → Market DE (`viewers` = zuschauer3, `share` = marktanteil3, `viewers_14_49`, `share_14_49`, `aired_on` = `timestamp(ausstrahlungsdatum)` bzw. `germanDate` je nach Format, `note` = plain(zusatzbemerkung + mitteilung)); `struktur_9` → Market US (`rating` = nationalrating, `rating_share`, `rank`, `viewers`, `overnight_rating`, `overnight_share`). Episode über Rubrik + `episodennummer`. Zahlen mit Komma (`'3,45'`) → Punkt; Zuschauer in Millionen-Angaben (`'1,2 Mio.'`) → absolute Zahl; nicht parsebar → `null` + Warnung. `rank` nicht ganzzahlig → `null` + Warnung. Fehlende Episode → `skipped` mit Grund. Quellen `stvcwebsite.struktur_8` / `stvcwebsite.struktur_9`.
  - `CharacterImporter` (`characters`): `struktur_7` → `Character` (`name` = charaktername, `actor_name`, `summary` = plain(vorschautext), `biography_character`/`biography_actor` = html, `rank`, `birth_date_text` = plain(charakter_geburtsdatum), `birth_place`, `actor_birth_date` = `germanDate`, `actor_birth_place`, `sort` = reihenfolge), Serie über Rubrik → `series()->syncWithoutDetaching`. Status wie Episoden (aktiv → Published).

- [ ] **Step 1: Failing Tests** – DE-Quote mit `'4,21'` Mio. Zuschauern und `'12,3'` % Marktanteil wird zu `viewers = 4210000`, `share = 12.30`; US-Zeile mit `rank = 'n/a'` → `rank null` und eine Warnung; Quote zu unbekannter Episode → kein Datensatz, `skipped`; Charakter aus Rubrik 28 hängt an Serie ENT; zweiter Lauf erzeugt keine doppelten Quoten.
- [ ] **Step 2:** Pest → FAIL.
- [ ] **Step 3:** Implementieren (Zahlenformate vorher an der echten Alt-DB stichprobenartig prüfen und als Unit-getestete Parser `LegacyNumbers::decimal()` / `::viewers()` in `app/Import/Legacy/LegacyNumbers.php` umsetzen).
- [ ] **Step 4:** Pest → PASS.
- [ ] **Step 5: Commit** – `"Import von Quoten und Charakteren"`

### Task 6: Magazin – News, Focuses, Focusserien

**Files:**
- Create: `app/Import/Importers/ArticleImporter.php`
- Test: `tests/Feature/Import/ArticleImportTest.php`

**Interfaces:**
- Consumes: `LegacyRubrics`, `Article`, `ArticleType`, `ArticleSeries`, `Tag`, `Author`.
- Produces `ArticleImporter` (`articles`):
  - `struktur_17` (News): Typ und Tag über `config('stvc-import.news_subdivisions')[unterteilung_id]`; `kicker` = schlagtitel, `title`, `lead` = plain(einleitung), `body` = html(inhalt), `source_name`/`source_url` aus `quellenname`/`quellenurl` bzw. `newsquellen` (bei `quellenauswahl` > 0), `source_url` nur übernehmen, wenn `http(s)://` (sonst Warnung), `views` = aufrufe, Autor = `authorForEditor(redakteur_id)` (+ `redakteur_id_zusatz` falls vorhanden) → `authors()->sync`, Serienbezug über `subdivision_series` → `series()->sync`. Workflow: `aktiv = 1` → Published mit `published_at = timestamp(erstellungsdatum)`, sonst Draft; `erstellungsdatum = 0` → Draft + Warnung. Legacy-IDs: Quelle `stvcwebsite.struktur_17` mit `id` **und** Quelle `stvcwebsite.struktur_17.index` mit `erstellungsdatum` (Dateiindex für Medien, Kommentare, Weiterleitungen).
  - `struktur_5` mit Rubrik 4, 5, 11, 20 (nicht 12): Typ `focus`, `title`, `lead` = plain(einleitung), `body` = html(inhalt), Tag = Unterteilungstitel, Serienbezug über Rubrik (20 → VOY) bzw. Unterteilung. Quelle `stvcwebsite.struktur_5`.
  - `artikelserien` → `ArticleSeries` (title, description = html); `struktur_6` → Typ `focus`, `article_series_id`, `part_number` = teilnummer. Quellen `stvcwebsite.artikelserien` / `stvcwebsite.struktur_6`.

- [ ] **Step 1: Failing Tests** – News mit Unterteilung „Kolumne“ wird `focus`, mit „Star Trek“ `news` + Tag „Star Trek“; News mit Unterteilung „Voyager“ hängt an Serie VOY; `aktiv = 0` → Draft; `erstellungsdatum = 0` → Draft + Warnung; Slug-Jahr = Jahr des Altdatums (`slug_year` 2003 für eine News vom 1.5.2003); zwei News mit gleichem Titel im selben Jahr bekommen eindeutige Slugs; `findByLegacy('stvcwebsite.struktur_17.index', 1037203414)` findet die News; `source_url = 'javascript:alert(1)'` wird nicht übernommen; Focusserie mit 3 Teilen ergibt 3 Artikel mit `part_number` 1–3 an einer `ArticleSeries`; idempotent.
- [ ] **Step 2:** Pest → FAIL.
- [ ] **Step 3:** Implementieren.
- [ ] **Step 4:** Pest → PASS.
- [ ] **Step 5: Commit** – `"Import von News, Focuses und Focusserien"`

### Task 7: Rezensionen und Archiv aus der Datenbank

**Files:**
- Create: `app/Import/Importers/ReviewImporter.php`, `ArchiveImporter.php`
- Test: `tests/Feature/Import/ReviewAndArchiveImportTest.php`

**Interfaces:**
- Consumes: `ArticleImporter`-Konventionen (Task 6), `ReviewSubject`, `ReviewSubjectType`, `ArchiveSection`, `ArchivePage`.
- Produces:
  - `ReviewImporter` (`reviews`): `struktur_2` (Buch: details `isbn`, `publisher` = verlag, `pages` = seitenanzahl, `price` = preis, `volume` = bandnummer), `struktur_4` (Film: details `year` = jahr, `country` = land, `runtime` = spielzeit, `director` = regie, `cast` = darsteller, `original_title`; scores `action`, `spannung`, `humor`, `erotik`, `anspruch`), `struktur_13` (Spiel: details `developer` = entwickler, `publisher`, `genre`, `release` = releasetermin, `website` = offiziellewebsite (nur http/https), `min_hardware`, `recommended_hardware`; scores `grafik`, `sound`, `bedienung`, `spieltiefe`, `multiplayer`) → `Article` Typ `review` mit `title`, `lead` = plain(vorschautext), `body` = html(inhalt/beschreibung) + Abschnitt „Kritik“/„Fazit“ (je als `<h2>` + html), `ReviewSubject` (`overall_score` = `LegacyRubrics::rating(note)`, Teilwertungen als Zahlen). Workflow wie Task 6. Quellen `stvcwebsite.struktur_2|4|13`.
  - `ArchiveImporter` (`archive`): `struktur_5` Rubrik 12 → `ArchivePage` in Section `technikcenter`; `struktur_11` → Section `kochrezepte`, `body` = html(inhalt_teil1) + `<h2>Zutaten</h2>` + html(zutatenliste) + html(inhalt_teil2). Status wie Task 6. Quellen `stvcwebsite.struktur_5` / `stvcwebsite.struktur_11`.

- [ ] **Step 1: Failing Tests** – Filmrezension mit `note` und Teilwertungen ergibt `ReviewSubject` Typ `film` mit numerischen `scores` und `overall_score` im Bereich 0–10; Buchrezension trägt ISBN in `details`; Rezept-Body enthält „Zutaten“ zwischen beiden Teilen; Technikcenter-Zeile landet in Section `technikcenter`; idempotent (keine zweite `ReviewSubject`).
- [ ] **Step 2:** Pest → FAIL.
- [ ] **Step 3:** Implementieren.
- [ ] **Step 4:** Pest → PASS.
- [ ] **Step 5: Commit** – `"Import von Rezensionen, Technikcenter und Kochrezepten"`

### Task 8: Hardcodierte Altseiten aus Dateien

**Files:**
- Create: `app/Import/Importers/FileArchiveImporter.php`, `app/Import/Legacy/LegacyHtmlPage.php`
- Test: `tests/Feature/Import/FileArchiveImportTest.php`, Fixtures `tests/Fixtures/Legacy/public_html/…` (kleine Beispieldateien je Seitentyp, Windows-1252-kodiert)

**Interfaces:**
- Produces:
  - `LegacyHtmlPage::fromFile(string $path): self` (liest Windows-1252/ISO-8859-1 → UTF-8, entfernt `<?php … ?>`); `title(): string` (aus `<h3>` im Inhaltsbereich, sonst letztes Element der Brotkrumen „Sie sind hier …“, sonst `<title>` ohne „Star Trek Voyager Center - “); `contentHtml(): string` – neueres Layout: Inhalt von `#inhalt` ohne `h1.abschnittsbezeichnungen`; altes Tabellenlayout (`technikcenter/*.php`): die Tabellenzelle mit dem meisten Text; Layout-Bilder (`graphics/`, `spacer.gif`, `position_*.gif`) und Navigation entfernt. Nutzt PHP-DOM (`Dom\HTMLDocument::createFromString`).
  - `FileArchiveImporter` (`files`): Dateien relativ zu `config('stvc.legacy.public_html')`: `technikcenter/*.php` → `technikcenter`; `dossiers/jahresrueckblicke/**/*.php` → `jahresrueckblicke` (`.doc`-Dateien als `attachments` der jeweiligen Jahresseite, gleicher Ordner); `intern/*.php` → `stvc-geschichte`; `serienguide/*/infos/*.php` → `description` der Serie (Serie über Ordnername `tng|ds9|classic|farscape`), wenn diese leer ist, sonst ArchivePage in `stvc-geschichte`; `dossiers/newsletterarchiv/*.htm*` → `newsletter-archiv`. Status Published, `published_at` = Datei-mtime. Quelle `file:<relativer pfad>`. Fehlt `public_html` in der Konfiguration → Importer meldet `skipped` (Grund `no_public_html`) statt Fehler.

- [ ] **Step 1: Failing Tests** (mit `config(['stvc.legacy.public_html' => base_path('tests/Fixtures/Legacy/public_html')])`) – alte Technikcenter-Tabellenseite ergibt ArchivePage mit Titel „Phaser & Phaserbänke“ und Text ohne Layout-Grafiken; neuere Seite liefert Inhalt aus `#inhalt` ohne „Ihr Standort“; Umlaute aus ISO-8859-1 korrekt; Jahresrückblick-`.doc` hängt als Attachment an der Seite; Newsletter landet in Section `newsletter-archiv`; fehlender Pfad → `skipped`; idempotent.
- [ ] **Step 2:** Pest → FAIL.
- [ ] **Step 3:** Implementieren. Fixture-Dateien als verkleinerte Kopien echter Seiten anlegen (ohne Zugangsdaten), nicht aus `DATEN/` committen, sondern abtippen/kürzen.
- [ ] **Step 4:** Pest → PASS.
- [ ] **Step 5: Commit** – `"Import hardcodierter Altseiten"`

### Task 9: Medien

**Files:**
- Create: `app/Import/Importers/MediaImporter.php`, `app/Import/Legacy/LegacyMediaLocator.php`
- Modify: `app/Support/HasStvcMedia.php` (nur falls nötig: GIF von Konvertierungen ausnehmen)
- Test: `tests/Feature/Import/MediaImportTest.php`, Fixtures `tests/Fixtures/Legacy/public_html/media/…` (winzige Testbilder)

**Interfaces:**
- Consumes: Legacy-IDs aus Tasks 4–8, `rubriken` (`ordnername`, `dateinamepraefix`, `bereiche.ordnername`).
- Produces:
  - `LegacyMediaLocator::cover(int $rubricId, string|int $index): ?string` und `::gallery(int $rubricId, string|int $index): array<int, string>` (sortiert nach Nummer) – Pfad `media/<bereich>/<rubrik>/<praefix>_<index>_titel.<ext>` bzw. `_<n>.<ext>`, Endungen `jpg|jpeg|JPG|gif|png`; nur wenn das Original fehlt, Fallback auf `…/vorschaubilder/…`.
  - `MediaImporter` (`media`): Titelbilder für Artikel (Index = `id`, bei News = `erstellungsdatum`), Episoden (Index = laufende Nummer), Charaktere, Rezensionen, Archivseiten → Collection `cover`; Galerien: Episodenbilder (`struktur_15`, Rubrik 24/32) → Episode `gallery`; Crew-Bilder (`struktur_19`), Wallpapers (`struktur_20`), Schiffsbilder (`struktur_21`) → Serie `gallery` mit Custom Property `caption` = plain(bezeichnung); News-Zusatzbilder `_1…_n`: Artikel haben keine Galerie – die Bilder werden auf die Medien-Disk kopiert (Pfad `articles/<article-id>/<datei>`) und als `<p><img src="…" alt="…"></p>` (relative URL, vom `HtmlSanitizer` erlaubt) ans Ende des Bodys angehängt; bereits angehängte Bilder (gleiche `src`) werden nicht erneut angehängt.
  - Idempotenz über Custom Property `legacy_path` am Media-Datensatz: existiert ein Media mit gleichem `legacy_path` am Modell, wird nichts kopiert. Bilder werden kopiert, nicht verschoben (`preservingOriginal()`).
  - Animierte GIFs: von WebP-Konvertierungen ausnehmen (`HasStvcMedia::registerMediaConversions` prüft `mime_type === 'image/gif'`), damit die Animation erhalten bleibt (Entscheid aus 1a-Übergaben).
  - Fehlende Datei → Warnung, kein Fehler.

- [ ] **Step 1: Failing Tests** – News mit Datei `media/artikel/news/news_1037203414_titel.jpg` bekommt `cover`; Original fehlt, nur `vorschaubilder/…` vorhanden → Thumbnail wird genommen + Warnung „nur Vorschaubild“; Episodenbild-Galerie mit `_1`, `_2`, `_10` in dieser Reihenfolge; Crew-Bild hat `caption`; zusätzliches News-Bild `_1.jpg` erscheint als `<img>` im Body; zweiter Lauf erzeugt keine weiteren Media; GIF hat keine WebP-Conversion; fehlende Datei → Warnung.
- [ ] **Step 2:** Pest → FAIL.
- [ ] **Step 3:** Implementieren (Dateizugriff über `config('stvc.legacy.public_html')`; Tests mit `Storage::fake`).
- [ ] **Step 4:** Pest → PASS.
- [ ] **Step 5: Commit** – `"Import der Medien"`

### Task 10: Kommentare

**Files:**
- Create: `app/Import/Importers/CommentImporter.php`
- Test: `tests/Feature/Import/CommentImportTest.php`

**Interfaces:**
- Consumes: `LegacyRubrics`, Legacy-IDs der Artikel/Episoden (Tasks 4, 6, 7), `Comment`.
- Produces `CommentImporter` (`comments`):
  - `artikelkommentare`: Ziel über `rubriken_id` + `artikelindex` (Rubrik 9 → News per `stvcwebsite.struktur_17.index`; 5 → `struktur_5`; 7/8 → Rezensionen `struktur_2`/`struktur_4`; 21/29/43/45/52/54/57 → Episode per laufender Nummer; 20 → Charakter); Felder: `legacy_nickname` = plain(benutzername), `body` = plain(kommentar), `created_at` = `timestamp(erstellungsdatum)`, `is_imported = true`, `is_hidden = false`. **Nicht** übernommen: `email`, `ip`, `angemeldet`. Quelle `stvcwebsite.artikelkommentare`.
  - `mediakommentare`: Ziel = Besitzer des Mediums (Rubrik 9 → News per `artikelindex`; Rubrik 23 → Episode per laufender Nummer), `legacy_nickname` leer → „Gast“. Quelle `stvcwebsite.mediakommentare` (Entscheid: Kommentare zu Einzelbildern hängen am Artikel bzw. an der Episode; Medien bekommen keine Legacy-ID).
  - Ziel nicht auffindbar → `skipped` (Grund `target_missing`) + Warnung.
  - Soft-gelöschte Kommentare bleiben gelöscht (Task 3).

- [ ] **Step 1: Failing Tests** – Kommentar zu einer News hängt an genau diesem Artikel, ist `is_imported` und nicht in `Comment::visible()`; `Comment` hat nach Import kein Attribut mit der Alt-E-Mail (Body/Nickname enthalten sie nicht, es gibt keine Spalte); Medienkommentar landet am Artikel; Kommentar zu fehlendem Artikel → `skipped`; ein nach dem ersten Import soft-gelöschter Kommentar ist nach dem zweiten Lauf weiterhin gelöscht und nicht doppelt vorhanden.
- [ ] **Step 2:** Pest → FAIL.
- [ ] **Step 3:** Implementieren.
- [ ] **Step 4:** Pest → PASS.
- [ ] **Step 5: Commit** – `"Import der Kommentare"`

### Task 11: Neue URLs und Weiterleitungen

**Files:**
- Create: `app/Routing/ContentUrl.php`, `app/Import/Importers/RedirectImporter.php`, `app/Import/Legacy/LegacyLinkRewriter.php`
- Test: `tests/Unit/Routing/ContentUrlTest.php`, `tests/Feature/Import/RedirectImportTest.php`

**Interfaces:**
- Produces:
  - `ContentUrl::for(Model $model): string` – relative Pfade, die Plan 1c als Routen umsetzt (verbindlicher Vertrag):
    - Serie: `/serien/{series}`
    - Episode mit Staffel: `/serien/{series}/staffel-{n}/{episode}`; ohne Staffel (Filme): `/serien/{series}/{episode}`
    - Charakter: `/serien/{erste-serie}/charaktere/{character}`
    - Artikel: `/magazin/{typ}/{slug_year}/{slug}` mit `typ` = `news` | `kolumnen` (focus) | `rezensionen` (review) | `specials` (special)
    - Archivseite: `/archiv/{section}/{page}`; Archiv-Section: `/archiv/{section}`
    - Autor: `/autoren/{author}`
  - `ContentUrl::overview(string $key): string` für Übersichten: `home` `/`, `series` `/serien`, `magazine` `/magazin`, `archive` `/archiv`, `community` `/community`, `imprint` `/impressum`.
  - `RedirectImporter` (`redirects`): erzeugt 301-Weiterleitungen (über `Redirect::updateOrCreate(['from_path' => …])`, Mutator normalisiert) für:
    - jedes importierte Element: `/<bereich>/<rubrik>/<praefix>_<index>.php` **und** `.stvc` (Bereich/Rubrik/Präfix aus `rubriken`/`bereiche`, Index wie in Task 9) → `ContentUrl::for()`;
    - `ressorts.stvc?ressortnummer=N` und `ressorts.php?ressortnummer=N` (Tabelle in `config('stvc-import.ressort_redirects')`: 1→home, 2/3→magazine, 4→archive, 5→home, 6→Serie VOY, 7→Serie ENT, 8→series, 9→community, 10→home, 11→imprint);
    - `rubriken.stvc?rubriknummer=N` (+ `.php`): Episodenguide-/Infos-Rubriken → Serie; News/Focuses/Rezensionen → `/magazin/{typ}`; Dossier-Rubriken → passende Archiv-Section; sonst Übersicht des Bereichs;
    - `index.stvc`, `index.php` → `/`; hardcodierte Dateien aus Task 8 (`file:`-Quellen) → ihre ArchivePage.
  - `LegacyLinkRewriter::rewrite(string $html): string` – ersetzt in importierten Rich-Text-Feldern `href`s, die auf alte interne URLs zeigen (`voyager-center.de`, `voyagercenter.de`, `stvc.de` oder relativ), durch das Weiterleitungsziel; unbekannte bleiben unverändert. Läuft als letzter Schritt von `RedirectImporter` über Article.body, Episode.content/critique/verdict, Character-Biografien, ArchivePage.body (über Eloquent speichern).

- [ ] **Step 1: Failing Tests**

```php
it('builds the public url contract', function () {
    $voy = Series::factory()->create(['title' => 'Raumschiff Voyager']);
    $s1 = Season::factory()->for($voy)->create(['number' => 1]);
    $ep = Episode::factory()->for($voy)->create(['season_id' => $s1->id, 'title' => 'Der Fürsorger, Teil 1']);
    expect(ContentUrl::for($ep))->toBe('/serien/raumschiff-voyager/staffel-1/der-fuersorger-teil-1');
    $a = Article::factory()->news()->published('2015-02-27')->create(['title' => 'Tod einer Legende']);
    expect(ContentUrl::for($a))->toBe('/magazin/news/2015/tod-einer-legende');
});

it('redirects old article urls in all spellings', function () {
    // importierte News mit index 1037203414
    runImport(/* … */ 'redirects');
    foreach (['/artikel/news/news_1037203414.php', '/Artikel/News/news_1037203414.stvc'] as $old) {
        expect(Redirect::where('from_path', Redirect::normalizePath($old))->value('to_url'))
            ->toBe(ContentUrl::for($news));
    }
});

it('maps ressort and rubric overview urls', function () { /* ressorts.stvc?ressortnummer=6 → /serien/raumschiff-voyager; rubriken.stvc?rubriknummer=9 → /magazin/news */ });
it('rewrites internal links inside imported bodies', function () { /* href="http://www.voyager-center.de/artikel/news/news_1037203414.stvc" → neue URL */ });
it('creates only 301 redirects and is idempotent', function () { /* zweiter Lauf: gleiche Anzahl */ });
```
- [ ] **Step 2:** Pest → FAIL.
- [ ] **Step 3:** Implementieren.
- [ ] **Step 4:** Pest → PASS.
- [ ] **Step 5: Commit** – `"Neue URL-Struktur, Weiterleitungen und Link-Umschreibung"`

### Task 12: Probelauf mit den echten Altdaten und Abnahme

**Files:**
- Create: `docs/superpowers/notes/2026-12-01-import-probelauf.md` (Ergebnis, keine personenbezogenen Daten)
- Modify: nach Bedarf Importer/Mapping für Befunde aus dem Probelauf (jeweils mit Regressionstest)

**Interfaces:**
- Consumes: alles aus Tasks 1–11.

- [ ] **Step 1:** Lokal (ddev) die Alt-DB laden wie im README (Task 1) und `STVC_LEGACY_PUBLIC_HTML` setzen. Das Backup liegt unter `DATEN/` (nicht committen, keine Dateien daraus ins Repo kopieren).
- [ ] **Step 2:** `ddev artisan migrate:fresh --seed && ddev artisan stvc:import --report=storage/logs/import-probelauf.json` – Laufzeit, Zähler und Exit-Code notieren.
- [ ] **Step 3:** Prüfen und dokumentieren: Soll-Mengen aus Spec §3 (806 Episoden, 795 Reviews, 2729 News, ca. 1250 Quoten, 2819 + 874 Kommentare) gegen `counts`; Anzahl Warnungen pro Typ mit den 10 häufigsten Ursachen; `LegacyText::hasResidue` über alle importierten Texte (0 Treffer erwartet, sonst Ursache beheben); 20 Stichproben (je 5 News, Episoden, Rezensionen, Archivseiten) inhaltlich gegen die Live-Seite stvc.de vergleichen.
- [ ] **Step 4:** Zweiter Lauf `stvc:import` → alle Zähler `created = 0`, keine neuen Media, gleiche Anzahl Weiterleitungen.
- [ ] **Step 5:** Befunde aus Step 3 beheben (TDD, je Befund ein Test mit nachgestelltem Altwert), Suite + `pint --test` grün, Notiz schreiben.
- [ ] **Step 6: Commit** – `"Import-Probelauf mit Altdaten und Korrekturen"`
