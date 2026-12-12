# Phase 2b – Forum: Implementierungsplan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Das alte STVC-Forum läuft auf stvc.de weiter. Struktur, alle Themen und Beiträge sind übernommen und sehen aus wie früher. Mitglieder schreiben mit Filaments Editor hinter einem strikten Filter, mit Emojis statt Smileys. Moderatoren moderieren im Frontend, inklusive Zusammenfügen. Dazu Abos, Ungelesen-Markierung, Suche und Weiterleitungen der alten Adressen.

**Architecture:**
- Eigene Domäne `app/Forum/` plus Modelle in `app/Models/` (`ForumCategory`, `Forum`, `ForumThread`, `ForumPost` usw.).
- **Importierte Kategorien, Foren, Themen und Beiträge behalten ihre Alt-ID als Primärschlüssel.** Neue Datensätze beginnen weit darüber (Auto-Increment-Start per Migration). So lassen sich alte Links in Beiträgen und alte URLs ohne Zuordnungstabelle umschreiben, und der wiederholte Import ist über den Primärschlüssel idempotent.
- Die Beiträge (383'061) kommen per Massen-`upsert` in Blöcken mit Änderungs-Hash, nicht über `upsertByLegacy` je Datensatz.
- Das Altformat wird beim Import einmalig in HTML umgewandelt (`LegacyPostConverter`). Neue Beiträge entstehen in Filaments `RichEditor` in Livewire-Komponenten ausserhalb des Panels. Alles, was gespeichert wird, läuft durch dieselbe Allowlist `ForumHtml::clean()`.
- Lesen über Controller und Blade wie in 1c, Schreiben und Moderation über Livewire mit Filament-Actions. Zähler stehen denormalisiert an Thema und Forum (`ForumCounters`).

**Tech Stack:** Laravel 13, Livewire, Filament 5 (RichEditor, Actions, Resources), symfony/html-sanitizer, Scout + Meilisearch, spatie/permission, spatie/laravel-activitylog, Pest 4 mit Browser-Tests, Tailwind 4.

**Spec:** `docs/superpowers/specs/2026-12-12-phase2-community-design.md`, Abschnitte „Forum (2b)“, „Präzisierungen nach dem Builder-Check“ und „Rahmenbedingungen“. Schnittstellen aus 2a: `docs/superpowers/notes/2026-12-12-phase2a-uebergaben.md`. Vorgängerplan und Muster: `docs/superpowers/plans/2026-12-12-phase2a-mitglieder.md`.

**Bestandsaufnahme des Altforums** (aus dem Altcode und dem Dump, Stand 2026-12-13, ohne Personendaten):
- **Datenbank `stvcforum`:** 5 Tabellen, das Schema steht in `DATEN/legacy/mysql/stvcforum.sql`, nicht in `.create`.
  - `kategorien` (9), `foren` (45), `themen` (2'887), `beitraege` (383'061, höchste ID 384'029), `status` (2'187).
  - Keine Unterforen, keine Lesemarkierungen. Löschungen waren hart, es gibt keine Ausblende-Flags.
  - Umfragen liegen in `stvcumfragen` und kommen erst in 2c.
- **Kodierung:**
  - Alle Textspalten sind `rawurlencode()` von bereits HTML-escaptem Text.
  - Zeilenumbrüche sind `%0D%0A`.
  - Umlaute stehen meist als Entities. 3'053 Beiträge enthalten rohe Windows-1252-Bytes (`%E4`, `%84`, `%93` …). Entities und Bytes mischen sich in derselben Spalte.
  - Rohes HTML war nie erlaubt; `<` steht als `&lt;`.
- **Themen:**
  - Der erste Beitrag ist ein normaler Beitrag. Massgeblich ist der früheste nach `(zeit, id)`, weil das Flag `ersterbeitrag` unzuverlässig ist.
  - `aktiv`: 1 = offen, 0 = geschlossen, 2 = normales Thema im Eventforum, -1 = Event wartet auf Freigabe.
  - `wichtig` = angepinnt. `punkteproeintrag` = -1 bedeutet den Standardwert.
- **Foren:**
  - `moderatoren` hat das Format `#nick1##nick2#`.
  - Exklusiv sind drei Foren: 36 (`spezial` = schiffsrat), 37 (moderation) und 41 (administration). `spezial` = event gilt nur für Forum 2.
- **`status`:** nur `statustyp` = '1' (Themen-Favorit). `zusatzangaben` = 1 heisst mit E-Mail. Es gibt nur 1'595 verschiedene Paare (Nick, Thema), deshalb deduplizieren.
- **Alte URLs** (`.htaccess`, `.stvc` → `.php`) unter `/community/forum/`:
  - `forumid-{id}[-zeitraum-{z}-seite-{n}].stvc` und `themaid-{id}[-seite-{n}][-ergebnisanzeigen].stvc`.
  - `beitragid-{id}.stvc` sowie die Formen `themen.php?forumid=`, `beitraege.php?themaid=&seite=` und `beitragid.php?…`.
  - Seitengrösse: 10 Beiträge pro Themenseite, 20 Themen pro Forenseite.
- **Unstimmigkeiten in den Daten:**
  - 8 verwaiste Beiträge (Themen-IDs 0, 308, 1164, 1581) und 1 Thema ohne Beiträge.
  - Zähler stimmen nicht: 23 Themen und 9 Foren.
  - Ein Ausreisser-Beitrag von 2026 (ID 384'029).
  - 37'591 Beiträge von 71 Nicknames gelöschter Mitglieder.
- **Formatcodes** (`community/funktionen/formatierungscodes.php`, Anzeige in `community/forum/beitraege.php:264-277`):
  - Pseudo-Tags: `<fett>`, `<kursiv>`, `<unterstrichen>`, `<bild>`, `<linie>`, `<zitat>`, `<url name>`, `<email name>`, `<br />`.
  - Geschweifte Codes: `{f}`, `{k}`, `{u}`, `{l ziel}`, `{b quelle}`, `{email an}`, `{z}`, `{ln}`, `{zt}` (bis Tiefe 7, oft unbalanciert), `{sp}`, `{c farbe}`, `{s zahl}`, `{s art}`, `{banner}`, `{media}`.
  - Smileys `:name` ohne Wortgrenze (17 GIFs in `community/forum/graphics/smileys/`).
  - Moderationsschilder `:closed:`, `:edit:`, `:verschoben:`, `:verbunden:` (`community/forum/graphics/modschilder/`).
  - Die 15 Smileys in `community/graphics/smileys/` gehören zum Gästebuch, nicht zum Forum.

## Global Constraints

**Qualität und Werkzeuge**
- Alles über ddev (`ddev exec …`, `ddev composer …`). Vor jedem Commit `timeout 600 ddev composer check` grün: Pint, Larastan Stufe 6 mit 0 Fehlern, Unit/Feature, Browser.
- Testläufe immer mit `timeout`. Vor Läufen nach Dateiänderungen `ddev mutagen sync`. Verwaiste `playwright run-server`-Prozesse beenden.
- Testhelfer bekommen eindeutige Präfixe (`forumTest…`), keine generischen globalen Funktionsnamen (Ruling P30 aus 1c).
- Nie `migrate:fresh` oder `db:wipe` auf der Dev-Datenbank: Sie enthält die echten Altmitglieder. Nur `migrate --force`.

**Commits**
- Deutsche Commit-Nachrichten, ohne Hinweis auf KI oder Claude, ohne Co-Authored-By.
- Signiert über 1Password: Hängt die Signatur, einmal wiederholen. Scheitert sie erneut, stoppen und alles gestaged lassen. Nie `--no-gpg-sign`.

**Daten und Datenschutz**
- Nichts aus `DATEN/` ins Repo. Einzige Ausnahme: die 17 Smiley-GIFs und 4 Moderationsschilder des Forums als Website-Grafiken unter `public/images/forum/`, ohne Personendaten.
- Der Altcode unter `DATEN/legacy/homedir/public_html/` darf **gelesen** werden.
- Keine Personendaten von Altmitgliedern (Nicknames, Inhalte, Adressen) in Tests, Fixtures, Doku oder Notizen. Testdaten nur aus Factories bzw. erfundenen Fixture-Zeilen. Der Import-Bericht nennt nicht zugeordnete Nicknames nur in der Konsole bzw. in `storage/`, nie im Repo.
- Private Inhalte tauchen nie in Suche, Sitemap, Feeds oder strukturierten Daten auf. Beiträge aus Foren mit Zugriff „nur Moderatoren“ bzw. „nur Admins“ zählen dazu.
- Mitgliederrechte prüfen immer `User::isVerifiedMember()`, nie nur „angemeldet“ (Übergabe 2a).
- Im Altformat werden E-Mail-Adressen entfernt (`LegacyText::stripEmails`, wie in 1b); `<email>` und `{email}` werden zu ihrem Linktext.

**Ausgabe und Darstellung**
- Beitragsinhalt nur als gespeichertes, von `ForumHtml::clean()` gefiltertes HTML ausgeben (`{!! !!}` ausschliesslich dafür). Alles andere escaped (`{{ }}`).
- Alle Seiten ab 375 px voll bedienbar, hell und dunkel. `assertAccessible()` aus `tests/Pest.php` für jede neue Seite in beiden Modi und mobil.
- Sprache der Oberfläche: Deutsch, Du-Form.
- Neues Routen-Präfix `forum` kommt in `Page::RESERVED_SLUGS` **und** `RedirectResolver::SITE_PREFIXES`.
- Seitengrössen in `config('stvc.forum')`: `posts_per_page` 20, `threads_per_page` 30, `search_per_page` 20. Pagination mit `?page=` wie im übrigen Frontend.

**IDs und Import**
- Auto-Increment-Start: `forum_categories` und `forums` 1'000, `forum_threads` 100'000, `forum_posts` 1'000'000. Altdatensätze behalten ihre Alt-ID; `is_legacy` = true.
- Alle Importe sind idempotent und wiederholbar. Was im neuen System geändert wurde (`locally_modified_at` gesetzt oder soft-gelöscht), überschreibt der Import nie.

## Review Focus

1. **Zugriffsbeschränkte Foren lecken über Nebenwege.** Ein Gast oder ein normales Mitglied darf einen Beitrag aus einem Forum „nur Moderatoren“ oder „nur Admins“ nirgends sehen: nicht in der Forenübersicht (Spalte „letzter Beitrag“), nicht per Beitrags-Permalink, Suche, Sitemap, Abo-Mail oder Zitat. Ein ausgeblendeter Beitrag erscheint ebenfalls nicht. Tests in Task 6, 7, 10 und 11.
2. **Bösartige Eingaben im Alt- und Neuformat.** `{l ziel="javascript:…"}`, `<bild>` mit `"` und `onerror`, `{c farbe="red;background:url(…)"}` sowie `<script>` oder `<iframe>` im Editor-HTML. Ein Link per `data:`-URL oder ein relatives Bild ausserhalb von `/images/forum/` darf nicht gespeichert werden. Tests in Task 2 und 3.
3. **Sehr lange Themen.** Ein Thema mit 2'000 Beiträgen: Letzte Seite, Permalink auf einen mittleren Beitrag und Forenseite laufen mit konstanter Anzahl Abfragen. Test in Task 6.
4. **Verschobene und zusammengefügte Themen.** Der Permalink eines Beitrags, die alte URL `themaid-N-seite-M` und `beitragid-N` führen nach Verschieben und Zusammenfügen auf die richtige Seite und den richtigen Anker. Tests in Task 8 und 12.
5. **Autoren ohne Profil.** Beiträge von nicht zurückgeholten Altkonten, gelöschten Altmitgliedern (Gastname), anonymisierten Konten und Mitgliedern, die ihre Beiträge anonymisiert haben. Erwartet: kein Fehler 500, kein Profil-Link, wo keiner sein darf, kein Nickname anonymisierter Konten im HTML. Test in Task 6 und 12.

---

### Task 1: Datenmodell Forum

**Files:**
- Create:
  - Migrationen `database/migrations/2026_12_13_100000_create_forum_tables.php` und `2026_12_13_100100_add_forum_columns_to_users.php`
  - `app/Models/ForumCategory.php`, `Forum.php`, `ForumThread.php`, `ForumPost.php`, `ForumSubscription.php`, `ForumThreadRead.php`, `ForumReport.php`, dazu Factories
  - `app/Forum/ForumAccess.php`, `app/Forum/ReportStatus.php`, `app/Forum/ForumCounters.php`, `app/Forum/ForumSlug.php`
  - `app/Policies/ForumPolicy.php`, `ForumThreadPolicy.php`, `ForumPostPolicy.php`
- Modify: `app/Models/User.php`, `config/stvc.php` (Abschnitt `forum`)
- Test: `tests/Feature/Forum/ForumModelTest.php`, `tests/Feature/Forum/ForumAccessTest.php`

**Interfaces:**
- Produces:
  - **`forum_categories`:** `id`, `name`, `description` nullable, `position` int, `is_legacy` bool, timestamps.
  - **`forums`:**
    - `id`, `category_id`, `name`, `slug` unique, `description` nullable, `position`.
    - `points_per_post` unsigned smallint, Standard 50.
    - `polls_allowed` bool, `access` (`ForumAccess`).
    - Zähler: `threads_count`, `posts_count`, `last_post_id` nullable.
    - `is_legacy`, timestamps.
    - Pivot `forum_moderator` (`forum_id`, `user_id`, unique).
  - **`forum_threads`:**
    - `id`, `forum_id`, `title`, `description` nullable.
    - `author_id` nullable, `author_name` nullable (Gastname), `author_hidden` bool (Task 12).
    - `is_closed`, `is_pinned` bool.
    - `points_per_post` nullable (null = Wert des Forums).
    - `views` unsigned int.
    - Zähler: `posts_count` (sichtbare Beiträge), `last_post_id` nullable, `last_posted_at` nullable.
    - `merged_into_id` nullable.
    - `locally_modified_at` nullable, `is_legacy`, `legacy_hash` char(40) nullable, timestamps, soft deletes.
    - Index (`forum_id`, `is_pinned`, `last_posted_at`).
  - **`forum_posts`:**
    - `id`, `thread_id`, `author_id` nullable, `author_name` nullable.
    - `author_hidden` bool (Anonymisierung, Task 12).
    - `subject` nullable, `body` longText (HTML, Cast `ForumHtmlCast` aus Task 2).
    - `is_hidden` bool, `edited_at` nullable, `edited_by_id` nullable.
    - `locally_modified_at` nullable, `is_legacy`, `legacy_hash` char(40) nullable, `created_at`, `updated_at`, soft deletes.
    - Index (`thread_id`, `created_at`, `id`) und (`author_id`).
  - **`forum_subscriptions`:** `user_id`, `thread_id` (unique Paar), `notify_by_email` bool, `notified_at` nullable, timestamps.
  - **`forum_thread_reads`:** `user_id`, `thread_id` (unique Paar), `last_read_at`.
  - **`forum_reports`:** `post_id`, `reporter_id`, `reason` (max. 500), `status` (`ReportStatus`: `open`, `resolved`, `dismissed`), `handled_by_id` nullable, `handled_at` nullable, timestamps. Unique (`post_id`, `reporter_id`).
  - **`users`:** `forum_notifications` bool, Standard true; `forum_marked_read_at` datetime nullable; `forum_legacy_subscriptions_imported_at` datetime nullable (Task 4).
  - **Auto-Increment-Start** wie in den Global Constraints (`ALTER TABLE … AUTO_INCREMENT = …` in der Migration, nur für MariaDB/MySQL).
  - **`ForumAccess`:** enum `All`, `Moderators`, `Admins` (Werte `all`, `moderators`, `admins`).
  - **Methoden an `Forum`:**
    - `scopeVisibleTo(Builder $q, ?User $viewer)`.
    - `isVisibleTo(?User $viewer): bool`.
    - `isModeratedBy(?User $user): bool`.
  - **Rechteregeln:**
    - Admin: Rolle `admin` und `isVerifiedMember()`.
    - Globaler Moderator: Rolle `moderator` und `isVerifiedMember()`.
    - Moderator des Forums: Pivot und `isVerifiedMember()`.
    - `All` sehen alle, auch Gäste. `Moderators` sehen Admins, globale Moderatoren und Moderatoren dieses Forums. `Admins` sehen nur Admins.
    - `isModeratedBy`: Admin, globaler Moderator oder Moderator dieses Forums.
  - **`ForumThread`:**
    - `scopeListed(Builder)`: nicht gelöscht, `merged_into_id` null.
    - `effectivePointsPerPost(): int`.
    - `url(?int $page = null): string` → `/forum/thema/{id}-{slug}` (mit `?page=` ab Seite 2).
    - `finalTarget(): self`: folgt `merged_into_id`, höchstens 10 Schritte.
  - **`ForumPost`:** `scopeVisibleTo(Builder, ?User)` (Moderatoren des Forums sehen ausgeblendete), `url(): string` → `/forum/beitrag/{id}`, `authorLabel(): string`, `authorProfileUrl(): ?string`.
  - **`ForumSlug::for(string $name): string`:** `Str::slug`; reserviert sind `thema`, `beitrag`, `suche`, `abos`, `moderation`, `gelesen`, `neues-thema`.
  - **`ForumCounters`:**
    - `thread(ForumThread $t): void` und `forum(Forum $f): void` rechnen Zähler, letzten Beitrag und `last_posted_at` aus sichtbaren, nicht gelöschten Beiträgen neu.
    - `rebuildAll(): void` macht dasselbe per SQL für alle Datensätze (für den Import).
  - **Policies:**
    - `ForumPolicy`: `view`, `createThread`, `moderate`.
    - `ForumThreadPolicy`: `view`, `reply`, `moderate`.
    - `ForumPostPolicy`: `view`, `update`, `delete`, `report`, `moderate`.
    - Regeln für eigene Beiträge stehen in Task 7, für Moderation in Task 8. In diesem Task nur `view*` und `moderate`.
  - **Anzeige des Autors** (`ForumPost::authorLabel()` und `authorProfileUrl()`):
    - `author_hidden` → „Anonymes Mitglied“, kein Link.
    - Anonymisiertes Konto → `displayName()` („Ehemaliges Mitglied“), kein Link.
    - Mitglied → Nickname, Link = `profileUrl()`.
    - Kein Konto → `author_name`, kein Link.

- [ ] **Step 1: Failing Tests**

  `ForumModelTest`:
  - Ein neues Forum ohne explizite ID bekommt eine ID ≥ 1'000, ein Beitrag eine ID ≥ 1'000'000.
  - Ein Beitrag mit expliziter ID 42 wird mit ID 42 gespeichert.
  - `ForumSlug::for('Thema')` liefert nicht `thema`, sondern `thema-1` bzw. einen eindeutigen Slug.
  - `ForumCounters::thread()` zählt ausgeblendete und gelöschte Beiträge nicht und setzt `last_post_id` auf den jüngsten sichtbaren Beitrag.
  - `finalTarget()` folgt einer Kette A→B→C bis C und bricht bei einem Zyklus ab, ohne Endlosschleife.
  - `authorLabel()` liefert für alle vier Autorenfälle den richtigen Text. `authorProfileUrl()` ist nur beim normalen Mitglied gesetzt.

  `ForumAccessTest`:
  - Gast und unbestätigtes Konto sehen `All`, aber weder `Moderators` noch `Admins`.
  - Ein Moderator von Forum A sieht ein `Moderators`-Forum A, aber kein `Moderators`-Forum B.
  - Ein globaler Moderator sieht beide, aber kein `Admins`-Forum.
  - Ein Admin sieht alles.
  - Ein Konto mit Rolle `admin` ohne bestätigte Adresse sieht nur `All`.
- [ ] **Step 2:** `timeout 180 ddev exec ./vendor/bin/pest tests/Feature/Forum` → FAIL.
- [ ] **Step 3:** Migrationen, Modelle, Enums, Policies (in `AuthServiceProvider` bzw. per Konvention), `ForumCounters` und `ForumSlug` umsetzen. Config `stvc.forum` mit den Seitengrössen.
- [ ] **Step 4:** Test → PASS, danach `timeout 600 ddev composer check` grün.
- [ ] **Step 5: Commit** – „Forum: Datenmodell, Zugriffsregeln und Zähler“

### Task 2: HTML-Filter und Smileys

**Files:**
- Create:
  - `app/Forum/ForumHtml.php`, `app/Casts/ForumHtmlCast.php`, `app/Forum/Smileys.php`
  - `public/images/forum/smileys/*.gif` (17 Dateien, aus `community/forum/graphics/smileys/`)
  - `public/images/forum/modschilder/{closed,edit,verschoben,verbunden}.jpeg`
- Modify: `app/Models/ForumPost.php` (Cast auf `body`)
- Test: `tests/Unit/Forum/ForumHtmlTest.php`, `tests/Unit/Forum/SmileysTest.php`

**Interfaces:**
- Produces:
  - **`ForumHtml::clean(string $html): string`:** eigene Allowlist, unabhängig von `App\Support\HtmlSanitizer`, mit `symfony/html-sanitizer`. Begründung: Die Bibliothek ist schon im Einsatz und blockiert standardmässig alles.
    - Erlaubte Elemente: `p`, `br`, `strong`, `b`, `em`, `i`, `u`, `s`, `del`, `ul`, `ol`, `li`, `blockquote`, `code`, `pre`, `hr`, `details`, `summary`.
    - `a` nur mit `href`, Schemata `http`, `https`, `mailto` und relativ. `rel="nofollow ugc noopener"` wird erzwungen.
    - `img` nur mit `src` und `alt`. `src` muss `https` sein oder relativ unter `/images/forum/` liegen. `loading="lazy"` und `referrerpolicy="no-referrer"` werden erzwungen. Andere relative Bilder werden nach der Filterung entfernt.
    - Verworfen samt Inhalt: dieselben Elemente wie `HtmlSanitizer::DROPPED_ELEMENTS`. Unbekannte Elemente werden entpackt, der Text bleibt.
    - Keine `style`-, `class`- oder `on*`-Attribute.
  - **`ForumHtmlCast`:** Jedes Schreiben über Eloquent läuft durch `ForumHtml::clean()`. Massen-Inserts (Import) rufen `clean()` selbst auf.
  - **`Smileys`:**
    - `Smileys::CODES`: die 17 Namen `bloed`, `rollendlachen`, `boese`, `troesten`, `haemischlachen`, `verdrehen`, `klatschen`, `weinen`, `loben`, `zustimmen`, `lol`, `zwinkern`, `wallbash`, `froehlich`, `hallo`, `titten`, `bier`.
    - `Smileys::replaceLegacy(string $text): string`: Altregel. `:name` ohne Beachtung der Gross- und Kleinschreibung, ohne Wortgrenze, längste Namen zuerst. Die Schilder `:closed:`, `:edit:`, `:verschoben:` und `:verbunden:` brauchen den schliessenden Doppelpunkt.
    - **Neue Beiträge bekommen keine Smiley-Codes** (Entscheid des Auftraggebers vom 2026-12-13: abgelöst durch Emojis). Emojis sind normaler Unicode-Text und bleiben beim Filtern erhalten. Smiley-Grafiken erscheinen nur in umgewandelten Altbeiträgen.
    - Ausgabe: `<img src="/images/forum/smileys/{name}.gif" alt=":{name}">`, bei den Schildern `alt="{Geschlossen|Bearbeitet|Verschoben|Verbunden}"`.

- [ ] **Step 1: Failing Tests**

  `ForumHtmlTest`:
  - `<script>alert(1)</script><p>x</p>` → `<p>x</p>`.
  - `<a href="javascript:alert(1)">x</a>` → ohne `href`.
  - `<a href="https://a.test">x</a>` → mit `rel="nofollow ugc noopener"`.
  - `<img src="http://a.test/b.png">` → entfernt. `<img src="https://a.test/b.png" onerror="x">` → nur `src`, `alt`, `loading` und `referrerpolicy`.
  - `<img src="/konto/einstellungen">` → entfernt. `<img src="/images/forum/smileys/lol.gif">` → bleibt.
  - `<p style="color:red" class="x">a</p>` → `<p>a</p>`. `<iframe src=…>` → weg.
  - `<details><summary>Spoiler</summary><p>x</p></details>` bleibt erhalten.
  - `ForumPost::create([… 'body' => '<script>x</script>ok'])` speichert `ok`.

  `SmileysTest`:
  - `Smileys::replaceLegacy()`: `Text:lol` → Bild. `:LOL` → Bild. `:haemischlachen` wird nicht als `:hallo` erkannt. `:closed` ohne schliessenden Doppelpunkt bleibt Text.
  - Emojis: `ForumHtml::clean('<p>Hallo 🖖🏽 👨‍🚀</p>')` liefert die Emojis unverändert (auch mit Hautton und ZWJ-Sequenz). Ein gespeicherter Beitrag mit Emojis liest sich unverändert aus der Datenbank (utf8mb4).
  - Neuer Beitrag mit `:lol` → bleibt Text (Test in Task 7).
- [ ] **Step 2:** `timeout 180 ddev exec ./vendor/bin/pest tests/Unit/Forum` → FAIL.
- [ ] **Step 3:** Implementieren. Die Grafiken aus `DATEN/legacy/homedir/public_html/community/forum/graphics/` kopieren (siehe Global Constraints).
- [ ] **Step 4:** Test → PASS. `timeout 600 ddev composer check`.
- [ ] **Step 5: Commit** – „Forum: HTML-Filter für Beiträge und Smileys“

### Task 3: Umwandlung des Altformats

**Files:**
- Create: `app/Forum/Legacy/LegacyForumText.php`, `app/Forum/Legacy/LegacyPostConverter.php`
- Test: `tests/Unit/Forum/LegacyPostConverterTest.php`

**Interfaces:**
- Consumes: `ForumHtml::clean()`, `Smileys::replaceLegacy()`, `LegacyText::stripEmails()`.
- Produces:
  - **`LegacyForumText::decode(?string $raw): string`:**
    - `%0D%0A`, `%0A` und `%0D` → `\n`; `%5C` entfernen.
    - Prozent-Bytes dekodieren und als **Windows-1252** nach UTF-8 umwandeln.
    - HTML-Entities dekodieren. `&curren;` direkt neben einer Ziffer → `€`.
    - Ergebnis ist Klartext. Für Titel, Beschreibungen, Kategorie- und Forennamen sowie den Beitragsbetreff.
  - **`LegacyPostConverter::toHtml(?string $raw, ?callable $postUrl = null): string`:** gefiltertes HTML für den Beitragsinhalt.

**Regeln für `toHtml` (Reihenfolge verbindlich):**
1. `LegacyForumText::decode()`, danach den ganzen Text HTML-escapen. Ab hier ist Benutzertext nie mehr Markup.
2. **Tokenizer statt Regex-Ersetzung:** Codes werden als Tokens erkannt und zu balanciertem HTML aufgebaut.
   - Ein nicht geschlossenes Element wird am Ende geschlossen.
   - Ein schliessender Code ohne Gegenstück bleibt als Text stehen.
   - Überkreuzte Verschachtelung wird beim schliessenden Code aufgelöst, indem die inneren Elemente geschlossen werden.
3. **Zuordnung** (alt und neu, ohne Unterschied der Schreibweise; Attributwerte mit `&quot;` oder `"`):

   | Altcode | HTML |
   |---|---|
   | `<fett>`, `{f}` | `strong` |
   | `<kursiv>`, `{k}` | `em` |
   | `<unterstrichen>`, `{u}` | `u` |
   | `<zitat>`, `{zt}` | `blockquote` |
   | `{sp}` | `<details><summary>Spoiler anzeigen</summary>…</details>` |
   | `{z}`, `<br />`, Zeilenumbruch | `br` |
   | `{ln}`, `<linie>` | `hr` |
   | `<url name="T">U</url>`, `{l ziel="U"}T{.l}` | `<a href="U">T</a>` (siehe Link-Regeln) |
   | `<bild>U</bild>`, `{b quelle="U"}` | https → `<img src="U" alt="Bild">`; sonst → `<a href="U">Bild: U</a>` |
   | `<email name="T">A</email>`, `{email an="A"}T{.email}` | nur `T`, ohne Adresse |
   | `{media}U{.media}`, `{media}U{/media}` | `<a href="U">U</a>` (Flash entfällt) |
   | `{c farbe=…}`, `{s zahl=…}`, `{s art=…}` | nur Inhalt, ohne Stil |
   | `{banner}…{.banner}`, `&thorn;.NNN&thorn;` | entfällt |

4. **Link-Regeln:**
   - Nur `http`, `https` und `mailto` (mailto entfällt ohnehin, siehe 3) oder relativ. Alles andere wird zum Text des Links.
   - `http(s)://(www.)voyager-center.de/` wird zu `/`.
   - `…/community/forum/beitragid-{N}.stvc` → `$postUrl(N)`, Standard `/forum/beitrag/{N}`.
   - `…/community/forum/themaid-{N}[-seite-{M}].stvc` → `/forum/thema/{N}`. Die Route korrigiert den Slug per 301.
5. Smileys und Schilder mit `Smileys::replaceLegacy()`, nur in Textabschnitten, nicht in Attributen.
6. Zeilen zu Absätzen: Doppelte Zeilenumbrüche trennen `<p>`, einfache werden `<br>`.
7. `LegacyText::stripEmails()` auf den Text. Zum Schluss `ForumHtml::clean()`.

- [ ] **Step 1: Failing Tests**

  `LegacyPostConverterTest` mit erfundenen Beispielen für jeden Fall, als Eingabe im Rohformat (`rawurlencode` von escaptem Text, mit `%0D%0A`):
  - `{f}fett{.f}` → `<strong>fett</strong>`; `<fett>a</fett>` (gespeichert als `%26lt%3Bfett%26gt%3B…`) → `<strong>a</strong>`.
  - Verschachtelte Zitate der Tiefe 3 → drei `blockquote`. `{zt}a` ohne Ende → geschlossenes `blockquote`. `a{.zt}` → Text `a{.zt}` ohne `blockquote`.
  - Überkreuzt `{f}{k}x{.f}y{.k}` → wohlgeformtes HTML (per `DOMDocument` geprüft) mit `x` fett und kursiv.
  - `{l ziel="javascript:alert(1)"}klick{.l}` → `klick` ohne `<a>`. `{l ziel="https://a.test/?a=1&amp;b=2"}x{.l}` → `href="https://a.test/?a=1&amp;b=2"`.
  - `{b quelle="https://a.test/x.png"}` → `<img src="https://a.test/x.png" alt="Bild" …>`. `{b quelle="http://a.test/x.png"}` → Link. `<bild>https://a.test/" onerror="x</bild>` → kein `onerror` im Ergebnis.
  - `{c farbe="red;background:url(x)"}rot{.c}` → `rot` ohne `style`.
  - `{sp}geheim{.sp}` → `details` mit `summary` „Spoiler anzeigen“.
  - Link auf `https://www.voyager-center.de/community/forum/beitragid-123.stvc` → `/forum/beitrag/123`.
  - Mit `%E4` und `%84%93`: korrekte Umlaute bzw. Anführungszeichen. `5%26curren%3B` → `5€`.
  - Text mit `&lt;script&gt;` → sichtbarer Text `<script>`, kein Element.
  - `Hallo:lol` → Text plus Smiley-Bild. `:closed:` → Schild.
  - `{email an="a@b.test"}schreib mir{.email}` → `schreib mir`, keine Adresse im Ergebnis.
  - Zwei Zeilenumbrüche → zwei `<p>`.
- [ ] **Step 2:** `timeout 180 ddev exec ./vendor/bin/pest tests/Unit/Forum/LegacyPostConverterTest.php` → FAIL.
- [ ] **Step 3:** Implementieren. Codes und Grenzfälle im Altcode `community/funktionen/formatierungscodes.php` und `community/forum/funktionen.php:182-208` nachlesen.
- [ ] **Step 4:** Test → PASS. `timeout 600 ddev composer check`.
- [ ] **Step 5: Commit** – „Forum: Altformat der Beiträge in sicheres HTML umwandeln“

### Task 4: Import des Forums

**Files:**
- Create:
  - `app/Import/Importers/ForumStructureImporter.php` (Key `forum_structure`)
  - `app/Import/Importers/ForumThreadImporter.php` (Key `forum_threads`)
  - `app/Import/Importers/ForumPostImporter.php` (Key `forum_posts`)
  - `app/Import/Importers/ForumSubscriptionImporter.php` (Key `forum_subscriptions`)
- Modify:
  - `config/database.php` (Verbindung `legacy_forum`), `phpunit.xml`, `.env.example`
  - `app/Import/ImporterRegistry.php`: Die vier Keys stehen in `ORDER` direkt nach `awards`, in dieser Reihenfolge.
  - `app/Import/Legacy/LegacyNickname.php` (Zuordnungsliste)
  - `tests/Support/LegacyFixtures.php`, `tests/Fixtures/Legacy/schema.sql` (Tabellen `kategorien`, `foren`, `themen`, `beitraege`, `status` mit Präfix)
- Test: `tests/Feature/Import/ForumImportTest.php`

**Interfaces:**
- Consumes: `LegacyNickname::resolve()`, `LegacyForumText`, `LegacyPostConverter`, `ForumCounters::rebuildAll()`.
- Produces:
  - **Verbindung `legacy_forum`:** wie `legacy_community`, Datenbank `env('LEGACY_FORUM_DB_DATABASE', 'legacy_stvcforum')`, Präfix `env('LEGACY_FORUM_DB_PREFIX', '')`. In `phpunit.xml`: Datenbank `test`, Präfix `legacy_stvcforum_`.
  - **`LegacyNickname::resolve()` mit Zuordnungsliste:** `config('stvc.legacy.nickname_aliases')` = Alt-Nickname → Nickname im neuen System. Die Liste wird aus der JSON-Datei `env('STVC_NICKNAME_ALIASES')` geladen (git-ignoriert, Standard: keine). Sie wird vor der normalen Auflösung angewendet.

**Regeln, wörtlich umsetzen:**
- **Struktur:**
  - Kategorien mit Alt-ID, Name dekodiert, `position` = `reihenfolge`.
  - Foren mit Alt-ID, `position` = `reihenfolge`, Slug über `ForumSlug` aus dem Titel, `polls_allowed` = `umfragen_erlauben`.
  - `access` aus `spezial`: `moderation` → `Moderators`; `administration` und `schiffsrat` → `Admins`. Sonst gilt: `exklusiv` = 1 → `Moderators`, sonst `All`.
  - Moderatoren aus `#nick#` über `LegacyNickname::resolve()` in den Pivot. Sie wirken erst, wenn das Konto `isVerifiedMember()` ist (Task 1).
  - Ein Forum mit `locally_modified_at` behält Name, Beschreibung, Zugriff, Position und Moderatoren. Das Backend (Task 5) setzt das Feld beim Speichern.
- **Themen:**
  - Alt-ID; Titel und Beschreibung dekodiert, Beschreibung `-` oder leer → null.
  - `author_id` per `resolve()`, sonst `author_name` = dekodierter Nickname.
  - `is_closed` = (`aktiv` = 0); `is_pinned` = (`wichtig` = 1).
  - `points_per_post` = null bei -1, sonst der Wert.
  - `views` = `aufrufe`; `created_at` = `erstellungszeit`.
  - Themen ohne Beiträge werden übersprungen (Report).
  - `legacy_hash` = sha1 der Quellspalten. Bei gleichem Hash, `locally_modified_at` oder soft-gelöscht: unverändert.
  - Upsert über den Primärschlüssel.
- **Beiträge:**
  - In Blöcken zu 1'000 nach `id` lesen (`chunkById` auf `legacy_forum`).
  - Pro Block die vorhandenen `legacy_hash`, `locally_modified_at` und `deleted_at` laden.
  - Nur neue und geänderte Beiträge per `upsert()` schreiben, ohne Eloquent-Events.
  - Felder:
    - `body` = `LegacyPostConverter::toHtml()`.
    - `subject` dekodiert, leer → null; der Betreff „Meldung vom Moderator“ bleibt.
    - `created_at` = `zeit`; `edited_at` = `editieren`.
    - `author_*` wie bei Themen.
  - Verwaiste Beiträge (Thema fehlt) werden übersprungen und gezählt.
  - Gehört der Beitrag zu einem Thema mit `merged_into_id`, kommt er ins `finalTarget()`.
  - Zeitstempel sind Unix-Sekunden, umgerechnet in `config('app.timezone')`.
- **Danach** `ForumCounters::rebuildAll()`. Der Ausreisser-Beitrag (ID 384'029) wird normal importiert; der Report nennt die Anzahl Beiträge nach 2019.
- **Abos:**
  - `status` mit `statustyp` = '1'. Paare (Nickname, Thema) werden dedupliziert; `notify_by_email` = 1, wenn ein Eintrag des Paars `zusatzangaben` = 1 hat.
  - Unbekannte Nicknames oder Themen werden übersprungen und gezählt.
  - Ein Abo, das im neuen System gekündigt wurde, legt der Import nicht neu an. Dafür setzt der Import `users.forum_legacy_subscriptions_imported_at`: Er läuft je Mitglied nur einmal.
- **Report** (`ImportReport`):
  - Zahlen angelegt, aktualisiert, unverändert und übersprungen je Typ, dazu verwaiste Beiträge.
  - Nicht zugeordnete Nicknames mit Häufigkeit, nur als Warnung in der Konsole, ohne Inhalte.
- `searchableModels()` von `ForumPostImporter` liefert `[ForumPost::class]`. Dafür genügt die Klasse; das Suchverhalten kommt in Task 11.

- [ ] **Step 1: Failing Tests**

  `ForumImportTest` mit erfundenen Fixture-Zeilen:
  - Kategorien und Foren mit IDs, Reihenfolge und Zugriff: `spezial` moderation, administration, schiffsrat sowie `exklusiv` = 1.
  - Moderator `#kirk#` → Pivot mit dem Konto `kirk`.
  - Thema mit `aktiv` = 0 ist geschlossen, `wichtig` = 1 ist angepinnt, `punkteproeintrag` = -1 ergibt null.
  - Beitrag eines unbekannten Nicknames → `author_name` gesetzt, `author_id` null.
  - Beitrag mit `{f}x{.f}` → `body` enthält `<strong>x</strong>`.
  - Verwaister Beitrag → nicht angelegt, im Report gezählt.
  - Zähler stimmen nach dem Import, auch wenn `antworten` im Altdatensatz falsch ist.
  - Zweiter Lauf → 0 angelegt, 0 aktualisiert. Geänderter Alttext → genau 1 aktualisiert.
  - Ein Beitrag mit `locally_modified_at` oder soft-gelöscht bleibt beim nächsten Lauf unverändert bzw. gelöscht.
  - Ein neuer Altbeitrag in einem zusammengeführten Thema landet im Zielthema.
  - Abos: zwei Statuszeilen desselben Paars → ein Abo mit `notify_by_email` aus der Zeile mit 1.
  - Die Zuordnungsliste ordnet `altnick` dem Konto `neunick` zu.
- [ ] **Step 2:** `timeout 300 ddev exec ./vendor/bin/pest tests/Feature/Import/ForumImportTest.php` → FAIL.
- [ ] **Step 3:** Implementieren.
- [ ] **Step 4:** Test → PASS. `timeout 600 ddev composer check`.
- [ ] **Step 5: Commit** – „Import: Forum mit Struktur, Themen, Beiträgen und Abos“

### Task 5: Forenstruktur im Backend

**Files:**
- Create:
  - `app/Filament/Resources/ForumCategories/…` (Resource, Form, Table, Pages nach dem Muster der bestehenden Resources)
  - `app/Filament/Resources/Forums/…`
  - `app/Policies/ForumCategoryPolicy.php`
- Modify: `app/Policies/ForumPolicy.php` (Backend-Rechte)
- Test: `tests/Feature/Filament/ForumResourcesTest.php`

**Regeln:**
- Nur Admins verwalten die Struktur. Die Redaktion sieht die Resources nicht.
- **Kategorien:** Name, Beschreibung, Reihenfolge per Drag & Drop (`reorderable('position')`).
- **Foren:**
  - Felder: Kategorie, Name, Slug (Vorschlag aus dem Namen, eindeutig, reservierte Wörter abgelehnt), Beschreibung, Punkte pro Beitrag (0–1'000, Standard 50), Umfragen erlaubt, Zugriff, Moderatoren.
  - Moderatoren: Mehrfachauswahl, Suche nach Nickname, nur nicht anonymisierte Konten.
  - Reihenfolge per Drag & Drop innerhalb der Kategorie.
- Speichern setzt `locally_modified_at`, damit der Import die Änderung nicht überschreibt.
- Löschen eines Forums oder einer Kategorie mit Themen ist gesperrt (Hinweis „Erst Themen verschieben“).
- Änderungen werden protokolliert (activitylog, Log `forum`).

- [ ] **Step 1: Failing Tests**
  - Ein Admin legt ein Forum an. Der Slug `thema` wird abgelehnt.
  - Ein Redakteur bekommt 403 auf die Liste.
  - Bearbeiten setzt `locally_modified_at`.
  - Löschen eines Forums mit Themen scheitert mit Meldung.
  - Moderator zuweisen → Pivot gesetzt.
- [ ] **Step 2:** Test → FAIL.
- [ ] **Step 3:** Implementieren.
- [ ] **Step 4:** Test → PASS. `timeout 600 ddev composer check`.
- [ ] **Step 5: Commit** – „Backend: Kategorien und Foren pflegen“

### Task 6: Forum lesen

**Files:**
- Create:
  - `app/Http/Controllers/Site/Forum/ForumIndexController.php`, `ForumController.php`, `ThreadController.php`, `PostPermalinkController.php`
  - `app/Forum/ThreadReads.php`
  - Views unter `resources/views/site/forum/` (`index`, `show`, `thread`, Partials `post`, `thread-row`, `author`)
- Modify:
  - `routes/web.php`, `config/stvc.php` (`community.nav`: Eintrag „Forum“ an erster Stelle)
  - `app/Models/Page.php` (RESERVED_SLUGS `forum`), `app/Routing/RedirectResolver.php` (SITE_PREFIXES `forum`)
  - `resources/views/site/home.blade.php` (Community-Kasten: Link „Zum Forum“)
- Test: `tests/Feature/Forum/ForumReadTest.php`, `tests/Browser/ForumPagesTest.php`

**Interfaces:**
- Produces:
  - **Routen**, alle im Layout `x-layouts.community` und registriert vor `/{page}`:
    - `forum.index` GET `/forum`.
    - `forum.show` GET `/forum/{forum:slug}`.
    - `forum.thread` GET `/forum/thema/{thread}-{slug?}` (`thread` numerisch).
    - `forum.post` GET `/forum/beitrag/{post}`.
  - **`ThreadReads`:**
    - `markRead(User $u, ForumThread $t): void`.
    - `unreadThreadIds(User $u, Collection $threads): array<int>`.
    - Ungelesen heisst: `last_posted_at` > `max(last_read_at, forum_marked_read_at, users.created_at)`. Eine Abfrage pro Liste, kein N+1.

**Regeln:**
- **Forenübersicht** im Aufbau des alten Forums: Kategorien als Abschnitte, darin die Foren.
  - Je Forum: Name, Beschreibung, Themen- und Beitragszahl, letzter Beitrag (Thema, Autor, Zeit) sowie die Markierung „neu“ für Angemeldete.
  - Nur Foren, die der Besucher sehen darf.
  - Mobil gestapelt statt Tabelle.
- **Forenseite:**
  - Angepinnte Themen zuerst, dann nach `last_posted_at` absteigend. 30 pro Seite.
  - Je Thema: Titel, Autor, Antworten, Aufrufe, letzter Beitrag, Kennzeichen geschlossen bzw. angepinnt und ungelesen.
  - Ab Seite 2 `noindex`.
- **Themenseite:**
  - 20 Beiträge pro Seite, nach (`created_at`, `id`). Anker `beitrag-{id}`.
  - Je Beitrag:
    - Autorenblock nach `authorLabel()`/`authorProfileUrl()`, Avatar (`thumb`) und Rang (`legacy_rank` bzw. „Kadett“) nur bei Mitgliedern mit Profil.
    - Datum, Betreff (falls vorhanden), Inhalt, „Bearbeitet am …“ bei `edited_at`.
  - Ausgeblendete Beiträge sehen nur Moderatoren des Forums, mit dem Hinweis „Ausgeblendet“.
  - Seiten 2+ sind indexierbar mit kanonischer URL auf sich selbst.
  - Ein falscher Slug führt per 301 zur kanonischen URL. Ein zusammengeführtes Thema führt per 301 zum `finalTarget()`. Ein gelöschtes oder nicht sichtbares Thema liefert 404.
  - Beim Aufruf erhöhen sich die Aufrufe um 1, höchstens einmal pro Sitzung und Thema, ohne `updated_at`. Angemeldete markieren das Thema als gelesen, ein Abo setzt `notified_at` zurück (Task 10).
- **Permalink:** `/forum/beitrag/{id}` → 302 auf die Themenseite, die den Beitrag enthält, plus `#beitrag-{id}`. Die Position zählt nur Beiträge, die der Besucher sehen darf. Nicht sichtbarer oder unbekannter Beitrag → 404.
- **Keine Abfragen pro Zeile:** Übersicht, Forenseite und Themenseite laden Autoren, Avatare, Profile und letzte Beiträge per Eager Loading.
- Die Brotkrumen (Startseite › Forum › Forum › Thema) laufen über das bestehende Muster in `PageMeta`.

- [ ] **Step 1: Failing Tests**

  `ForumReadTest`:
  - Gast sieht in der Übersicht nur `All`-Foren. Die Spalte „letzter Beitrag“ verrät nichts aus einem `Moderators`-Forum, und `/forum/{slug}` eines solchen Forums liefert für Gäste 404.
  - Themenseite: Ein ausgeblendeter Beitrag fehlt für Gäste und erscheint für den Moderator mit „Ausgeblendet“.
  - Falscher Slug → 301. Zusammengeführtes Thema → 301 aufs Ziel.
  - Permalink auf den 45. von 50 Beiträgen → `?page=3#beitrag-…`. Permalink auf einen ausgeblendeten Beitrag → 404 für Gäste.
  - Ein Thema mit 2'000 Beiträgen (Factory, `createQuietly`): Die Abfragen für Seite 1 und für die letzte Seite unterscheiden sich nicht, beide höchstens 15. Die Forenseite mit 60 Themen hat ebenfalls eine konstante Zahl.
  - Alle vier Autorenfälle rendern ohne Fehler. Beim anonymisierten Konto und bei `author_hidden` steht der Nickname nicht im HTML.
  - Ungelesen: neues Thema nach dem letzten Lesen → „neu“. Nach dem Aufruf → nicht mehr.
  - Aufrufe: zwei Aufrufe in derselben Sitzung → +1.
  - `forum` steht in `RESERVED_SLUGS` und `SITE_PREFIXES`; die Community-Navigation enthält „Forum“.
- [ ] **Step 2:** Test → FAIL.
- [ ] **Step 3:** Implementieren. Struktur nach dem alten Forum (`community/forum/templates/`) im Design aus Phase 1.
- [ ] **Step 4:** Test → PASS. Browser:
  - `/forum`, eine Forenseite und eine Themenseite mit Zitat, Bild und Smiley, jeweils `assertAccessible()` hell und dunkel.
  - 375 px ohne horizontales Scrollen, auch mit einem langen Link und einem breiten Bild im Beitrag.
  - `timeout 600 ddev composer check`.
- [ ] **Step 5: Commit** – „Forum: Übersicht, Foren und Themen lesen“

### Task 7: Schreiben mit Editor

**Files:**
- Create:
  - `app/Livewire/Forum/NewThread.php`, `app/Livewire/Forum/ReplyForm.php`, `app/Livewire/Forum/EditPost.php` mit Views
  - `app/Forum/Editor/ForumEditor.php` (RichEditor-Konfiguration)
  - `app/Forum/Editor/ImageUrlPlugin.php`
  - `app/Forum/Actions/CreateThread.php`, `CreateReply.php`, `UpdatePost.php`, `DeleteOwnPost.php`
  - `app/Forum/Events/ForumPostCreated.php`, `ForumPostDeleted.php`
- Modify: `routes/web.php`, `resources/views/site/forum/thread.blade.php`, `app/Policies/ForumPostPolicy.php`, `ForumThreadPolicy.php`, `ForumPolicy.php`
- Test: `tests/Feature/Forum/ForumWriteTest.php`, `tests/Browser/ForumEditorTest.php`

**Interfaces:**
- Consumes: `ForumHtml`, `ForumCounters`, Policies.
- Produces:
  - **Routen** (Gruppe `member`):
    - `forum.threads.create` GET `/forum/{forum:slug}/neues-thema`.
    - `forum.posts.edit` GET `/forum/beitrag/{post}/bearbeiten`.
    - Antworten steht als Formular unter der letzten Seite des Themas.
  - **`ForumEditor::make(string $name): RichEditor`:**
    - Werkzeuge: fett, kursiv, unterstrichen, durchgestrichen, Liste, nummerierte Liste, Zitat, Link, Code, Codeblock, „Bild (URL)“, rückgängig/wiederholen.
    - Kein Upload (`fileAttachments` aus).
  - **`ImageUrlPlugin`:** ein `RichContentPlugin` mit dem Werkzeug „Bild (URL)“. Es öffnet einen Dialog mit URL (Pflicht, `https://`) und Alternativtext und fügt per Editor-Befehl ein Bild ein. API in `vendor/filament/forms/docs` bzw. im Quelltext von `RichEditor` nachlesen.
  - **Speicher-Pipeline** (alle Actions): Editor-HTML → Cast `ForumHtmlCast`. Keine Smiley-Umwandlung; Emojis tippen Mitglieder direkt (Tastatur bzw. Emoji-Auswahl des Systems). Ist der Inhalt nach dem Filtern ohne Text und ohne Bild, gilt das Formular als leer („Bitte schreib einen Beitrag.“).
  - **`event(new ForumPostCreated($post))`** nach jedem neuen Beitrag. **`event(new ForumPostDeleted($post, $by))`** nach jedem Löschen. 2c hängt hier die Punkte an.

**Regeln:**
- Schreiben dürfen nur `isVerifiedMember()` in sichtbaren Foren. In geschlossenen Themen nur Moderatoren des Forums.
- **Rate-Limits:** Antworten 1 pro 20 Sekunden je Mitglied; neue Themen 5 pro Stunde. Moderatoren sind ausgenommen.
- **Neues Thema:** Titel 3–120 Zeichen (Plain-Text, getrimmt), Beschreibung optional bis 255, erster Beitrag. Der Ersteller abonniert das Thema (`notify_by_email` = `forum_notifications` des Mitglieds).
- **Antwort:** wie oben, abonniert ebenfalls. Danach Weiterleitung auf den Permalink des neuen Beitrags.
- **Zitieren:** Der Knopf „Zitieren“ an einem Beitrag füllt das Antwortformular mit `<blockquote><p><strong>{authorLabel} schrieb:</strong></p>{body}</blockquote><p></p>`. Nur sichtbare Beiträge lassen sich zitieren.
- **Eigene Beiträge:**
  - Bearbeiten jederzeit; setzt `edited_at`, `edited_by_id` und `locally_modified_at`.
  - Löschen nur den eigenen letzten Beitrag im Thema, solange niemand geantwortet hat und es nicht der erste Beitrag eines Themas mit Antworten ist. Löschen ist soft-delete.
  - Sonst ist der Knopf nicht da, und die Policy sagt nein.
- Länge: Inhalt höchstens 50'000 Zeichen nach dem Filtern.
- Filament-Assets (`@filamentStyles`, `@filamentScripts`) werden nur auf Seiten mit Editor geladen, über `@push('head')` bzw. einen Slot im Community-Layout.
  - Der Editor übernimmt die Farb-Tokens aus Phase 1 (`resources/css/forum-editor.css`), hell und dunkel.
  - **Erster Schritt der Umsetzung ist ein Prüf-Durchstich:** Editor auf einer Seite rendern, absenden, hell, dunkel, 375 px.
  - Scheitert das Einbinden ausserhalb des Panels, wird im Ledger entschieden (Ruling). Ein fremder Editor ist dabei ausgeschlossen.

- [ ] **Step 1: Failing Tests**

  `ForumWriteTest` (Livewire-Tests):
  - Ein bestätigtes Mitglied legt ein Thema an → Thema, erster Beitrag, Abo, `ForumPostCreated` gefeuert, Zähler von Thema und Forum aktualisiert.
  - Ein unbestätigtes Konto → 403. Gast → Weiterleitung zur Anmeldung.
  - Antwort mit `<script>` und `<p onclick="x">a</p>` → gespeichert ohne beides.
  - Antwort in ein geschlossenes Thema: Mitglied → abgelehnt, Moderator → erlaubt.
  - Zweite Antwort innerhalb von 20 Sekunden → Meldung „Bitte warte kurz“.
  - Zitieren eines ausgeblendeten Beitrags → abgelehnt.
  - Bearbeiten des eigenen Beitrags setzt `edited_at`. Fremder Beitrag → 403.
  - Eigenen letzten Beitrag löschen → soft-gelöscht, `ForumPostDeleted`. Nach einer fremden Antwort → nicht erlaubt.
  - Leerer Inhalt (`<p></p>`) → Validierungsfehler.
  - `:lol` im Text bleibt Text, kein Bild. `Hallo 🖖` wird mit Emoji gespeichert und angezeigt.
- [ ] **Step 2:** Test → FAIL.
- [ ] **Step 3:** Prüf-Durchstich, dann Implementierung.
- [ ] **Step 4:** Test → PASS. Browser `ForumEditorTest`:
  - Thema anlegen und antworten über die Oberfläche, fett und Zitat.
  - `assertAccessible()` hell und dunkel, 375 px.
  - `timeout 600 ddev composer check`.
- [ ] **Step 5: Commit** – „Forum: Themen und Antworten mit Editor schreiben“

### Task 8: Moderation im Frontend

**Files:**
- Create:
  - `app/Forum/Moderation/HidePost.php`, `DeletePost.php`, `MergePosts.php`, `ModeratePost.php` (Bearbeiten durch Moderatoren)
  - `app/Forum/Moderation/CloseThread.php`, `PinThread.php`, `RenameThread.php`, `MoveThread.php`, `MergeThreads.php`, `DeleteThread.php`
  - `app/Livewire/Forum/ThreadModeration.php` (Filament-Actions am Thema und je Beitrag) mit View
- Modify: `resources/views/site/forum/thread.blade.php`, Policies
- Test: `tests/Feature/Forum/ForumModerationTest.php`, `tests/Browser/ForumModerationTest.php`

**Regeln:**
- **Wer:** alle mit `Forum::isModeratedBy()`. Bedienung direkt an Thema und Beitrag, über ein Menü „Moderation“ mit Bestätigungsdialogen (Filament-Actions in Livewire).
- **Beitrag:**
  - **Bearbeiten:** Vermerk „Bearbeitet von der Moderation am …“, d. h. `edited_by_id` ≠ Autor.
  - **Ausblenden/Einblenden:** `is_hidden`. Der erste Beitrag eines Themas lässt sich nicht ausblenden; dafür das Thema löschen.
  - **Löschen:** soft-delete mit `ForumPostDeleted`. Der erste Beitrag nur zusammen mit dem Thema.
- **Beiträge zusammenfügen:**
  - Im Moderationsmodus Beiträge per Kontrollkästchen auswählen.
  - Nur Beiträge desselben Themas **und desselben Autors** (gleiches `author_id` bzw. gleicher `author_name`), mindestens zwei.
  - Ergebnis: Der früheste behält ID und Zeit. Inhalte werden chronologisch mit `<hr>` verbunden. `edited_at` gesetzt. Die übrigen werden soft-gelöscht, **ohne** `ForumPostDeleted`, weil keine Punkte abgezogen werden.
- **Thema:**
  - **Schliessen/Öffnen** (`is_closed`), **Anpinnen/Lösen** (`is_pinned`).
  - **Umbenennen:** Titel und Beschreibung.
  - **Verschieben** in ein anderes Forum, das der Moderator ebenfalls moderiert.
  - **Löschen:** soft-delete von Thema und Beiträgen, `ForumPostDeleted` je Beitrag.
- **Themen zusammenfügen:**
  - Zielthema per ID oder URL. Es muss sichtbar sein, ein anderes Thema sein und ein Forum betreffen, das der Moderator moderiert.
  - Alle Beiträge wandern ins Ziel; die Reihenfolge ergibt sich aus `created_at`.
  - Die Quelle bekommt `merged_into_id` und leitet weiter. Abos der Quelle wandern ins Ziel, ohne Dubletten.
- Jede Aktion setzt `locally_modified_at` an den betroffenen Themen und Beiträgen und rechnet die Zähler von Themen und Foren neu (`ForumCounters`).
- **Protokoll:** jede Aktion per `activity('forum')` mit Ereignisnamen:
  - `post-edited`, `post-hidden`, `post-unhidden`, `post-deleted`, `posts-merged`
  - `thread-closed`, `thread-opened`, `thread-pinned`, `thread-unpinned`, `thread-renamed`, `thread-moved`, `threads-merged`, `thread-deleted`
  - Eigenschaften nur IDs, keine Inhalte.

- [ ] **Step 1: Failing Tests**

  `ForumModerationTest`:
  - Ein Mitglied ohne Rechte → keine Aktion möglich (403 bzw. Action nicht sichtbar).
  - Moderator von Forum A kann in Forum B nichts.
  - Ausblenden → Gast sieht den Beitrag nicht, Zähler sinkt, Protokolleintrag `post-hidden`.
  - Beiträge zusammenfügen: zwei Beiträge desselben Autors → ein Beitrag mit beiden Inhalten, `ForumPostDeleted` nicht gefeuert. Verschiedene Autoren → abgelehnt.
  - Themen zusammenfügen: Die Quelle leitet per 301 weiter. Der Permalink eines verschobenen Beitrags zeigt auf die richtige Seite im Ziel. Abos sind ohne Dublette übertragen.
  - Verschieben in ein nicht moderiertes Forum → abgelehnt. Erlaubtes Verschieben → Zähler beider Foren stimmen.
  - Schliessen → normales Mitglied kann nicht mehr antworten.
  - Ein erneuter Import (Task 4) ändert ein moderiertes Thema nicht zurück.
- [ ] **Step 2:** Test → FAIL.
- [ ] **Step 3:** Implementieren.
- [ ] **Step 4:** Test → PASS. Browser: Moderationsmenü bedienbar mit Tastatur, `assertAccessible()` hell und dunkel, 375 px. `timeout 600 ddev composer check`.
- [ ] **Step 5: Commit** – „Forum: Moderation im Frontend mit Zusammenfügen“

### Task 9: Meldungen und Verwarnungen

**Files:**
- Create:
  - `app/Livewire/Forum/ReportPost.php`, `app/Livewire/Forum/ReportQueue.php` mit Views
  - `app/Models/MemberWarning.php`, Migration `2026_12_13_100200_create_member_warnings_table.php`, Factory
  - `app/Forum/Moderation/WarnMember.php`
  - `app/Import/Importers/WarningImporter.php` (Key `warnings`, in `ORDER` nach `forum_subscriptions`)
- Modify:
  - `routes/web.php`, `resources/views/site/forum/thread.blade.php`
  - `app/Filament/Resources/Members/…` (Relation „Verwarnungen“, nur Admins)
  - `resources/views/site/account/…` (eigene Verwarnungen)
  - Fixtures (`users_delikte` mit Präfix `legacy_stvc_`)
- Test: `tests/Feature/Forum/ForumReportTest.php`, `tests/Feature/Members/MemberWarningTest.php`, `tests/Feature/Import/WarningImportTest.php`

**Interfaces:**
- Produces:
  - **`member_warnings`:** `id`, `user_id`, `issued_by_id` nullable, `issued_by_name` nullable (Alt-Moderator ohne Konto), `post_id` nullable, `level` tinyint 1–5, `reason` (max. 255), `is_active` bool, `issued_at`, timestamps. `MemberWarning implements LegacyMapped` (Quelle `stvc.users_delikte`).
  - **`User::warnings(): HasMany`.** 2c liest die Summe aus dieser Tabelle.
  - **Routen:** `forum.moderation.reports` GET `/forum/moderation/meldungen` (Gruppe `member`, nur wer mindestens ein Forum moderiert, sonst 403).

**Regeln:**
- **Melden:**
  - Jedes bestätigte Mitglied meldet einen sichtbaren fremden Beitrag mit Grund (10–500 Zeichen). Pro Beitrag und Mitglied eine Meldung.
  - Rate-Limit 10 pro Stunde.
  - Antwort: „Danke, die Moderation sieht sich das an.“
- **Meldeliste:**
  - Offene Meldungen aus Foren, die der Betrachter moderiert, mit Thema, Auszug (Plain-Text, 200 Zeichen), Grund, Melder und Link zum Beitrag.
  - Aktionen „Erledigt“ und „Verwerfen“ setzen Status, `handled_by_id` und `handled_at` und werden protokolliert (`report-resolved`, `report-dismissed`).
  - Die Seite ist `noindex`. In der Community-Navigation erscheint für Moderatoren „Moderation“ mit der Anzahl offener Meldungen.
- **Verwarnen:**
  - An einem Beitrag (Moderationsmenü): Stufe 1–5 und Grund. Nur bei Autoren mit Konto, nicht bei sich selbst.
  - Protokoll `member-warned`. Sperren bleibt Sache der Admins im Backend (nicht in 2b).
- **Sichtbarkeit:** Das Mitglied sieht seine Verwarnungen unter `/konto`, Admins im Backend. Sonst niemand, auch nicht im Profil.
- **Import `users_delikte`:**
  - Pro Zeile eine Verwarnung über `upsertByLegacy`; `nickname` per `resolve()` (ohne Konto → übersprungen und gezählt).
  - `moderator` per `resolve()`, sonst `issued_by_name`. `is_active` = (`gueltig` = '1'); `issued_at` = `zeit`.
  - Begründung dekodiert mit `LegacyForumText::decode()`.

- [ ] **Step 1: Failing Tests**
  - Melden: zweite Meldung desselben Mitglieds → abgelehnt. Meldung eines nicht sichtbaren Beitrags → 404.
  - Die Meldeliste zeigt einem Moderator von Forum A nur Meldungen aus A. Ein normales Mitglied → 403.
  - Erledigen setzt den Status und schreibt das Protokoll.
  - Verwarnen erzeugt `MemberWarning` mit Stufe. Stufe 6 → Validierungsfehler. Sich selbst → abgelehnt.
  - Eigene Verwarnungen erscheinen unter `/konto`, im öffentlichen Profil nicht.
  - Import: eine Fixture-Zeile mit `gueltig` = '0' → `is_active` false. Zweiter Lauf → unverändert. Unbekannter Nickname → übersprungen.
- [ ] **Step 2:** Test → FAIL.
- [ ] **Step 3:** Implementieren.
- [ ] **Step 4:** Test → PASS. Browser: Meldeliste `assertAccessible()` hell und dunkel, 375 px. `timeout 600 ddev composer check`.
- [ ] **Step 5: Commit** – „Forum: Beiträge melden, Meldeliste und Verwarnungen“

### Task 10: Abos, Ungelesen und Benachrichtigungen

**Files:**
- Create:
  - `app/Http/Controllers/Site/Forum/SubscriptionController.php`
  - `app/Notifications/ForumReplyNotification.php`, `app/Forum/Listeners/NotifySubscribers.php`
  - View `resources/views/site/forum/subscriptions.blade.php`, Mail `resources/views/mail/forum-reply.blade.php`
- Modify:
  - `routes/web.php`
  - `app/Livewire/Account/AccountSettings.php` (Schalter „E-Mail bei neuen Antworten in abonnierten Themen“ = `forum_notifications`)
  - `resources/views/components/layouts/community.blade.php` (Zähler am Eintrag „Forum“)
  - Themenseite (Knopf „Abonnieren“/„Abo beenden“, „Alle als gelesen markieren“ auf der Übersicht)
- Test: `tests/Feature/Forum/ForumSubscriptionTest.php`

**Interfaces:**
- Produces:
  - **Routen** (Gruppe `member`):
    - `forum.subscriptions` GET `/forum/abos`: abonnierte Themen, ungelesene zuerst.
    - `forum.subscribe` POST und DELETE `/forum/thema/{thread}/abo`.
    - `forum.read-all` POST `/forum/gelesen`: setzt `forum_marked_read_at` = jetzt.
  - **`NotifySubscribers`** hört auf `ForumPostCreated`.

**Regeln:**
- **Benachrichtigung, gebündelt:**
  - Pro Abo höchstens eine Mail, bis der Abonnent das Thema wieder aufruft. Eine Mail geht nur, wenn `notified_at` null ist; danach wird es gesetzt. Der Aufruf des Themas setzt es zurück (Task 6).
  - Keine Mail an den Autor selbst.
  - Keine Mail, wenn `notify_by_email` false oder `forum_notifications` false ist.
  - Keine Mail an Konten, die nicht `isVerifiedMember()` sind oder das Forum nicht mehr sehen dürfen.
  - Keine Mail bei ausgeblendeten Beiträgen.
- **Mail:**
  - Gequeuet, Betreff „Neue Antwort in: {Titel}“.
  - Inhalt: Autor (`authorLabel`), Auszug als Plain-Text bis 300 Zeichen, Link auf den Permalink und Link zum Abo-Abbestellen (signierte URL, ohne Anmeldung, setzt `notify_by_email` = false).
- **Hinweis im Community-Bereich:** Am Navigationseintrag „Forum“ steht für Angemeldete die Anzahl abonnierter Themen mit ungelesenen Beiträgen. Höchstens eine Abfrage pro Seitenaufruf, nicht im Seiten-Cache.
- `MemberAnonymized` löscht Abos und Lesemarkierungen des Kontos (Listener in Task 12).

- [ ] **Step 1: Failing Tests** (`Notification::fake`):
  - Zwei Antworten nacheinander → genau eine Mail an den Abonnenten. Nach dem Aufruf des Themas löst die nächste Antwort wieder eine Mail aus.
  - Keine Mail an den Autor, bei `forum_notifications` false, an unbestätigte Konten, bei Verlust des Zugriffs oder bei einem ausgeblendeten Beitrag.
  - Der Abbestell-Link mit gültiger Signatur setzt `notify_by_email` false. Manipuliert → 403.
  - `/forum/abos` listet ungelesene zuerst. „Alle als gelesen“ entfernt alle Markierungen.
  - Der Navigationszähler zeigt 2 bei zwei ungelesenen Abos. Zwei Benutzer nacheinander bei warmem Cache: kein Zähler des vorigen Benutzers.
- [ ] **Step 2:** Test → FAIL.
- [ ] **Step 3:** Implementieren.
- [ ] **Step 4:** Test → PASS. Browser: `/forum/abos` `assertAccessible()` hell und dunkel, 375 px. `timeout 600 ddev composer check`.
- [ ] **Step 5: Commit** – „Forum: Abos, Ungelesen-Markierung und Benachrichtigungen“

### Task 11: Forensuche und Sitemap

**Files:**
- Create: `app/Search/ForumSearch.php`, `app/Http/Controllers/Site/Forum/ForumSearchController.php`, View `resources/views/site/forum/search.blade.php`
- Modify:
  - `app/Models/ForumPost.php` (`Searchable`)
  - `config/scout.php` (Index-Einstellungen für `ForumPost`)
  - `app/Seo/Sitemap.php`, `routes/web.php`, Forenübersicht (Suchfeld)
- Test: `tests/Feature/Forum/ForumSearchTest.php`, Ergänzung in `tests/Feature/Site/SitemapTest.php` (bzw. dem bestehenden Sitemap-Test)

**Interfaces:**
- Produces:
  - **Route** `forum.search` GET `/forum/suche?q=…` (`noindex`).
  - **`ForumPost::toSearchableArray()`:** `id`, `thread_id`, `forum_id`, `title` (Thementitel), `text` (`PlainText::from(body)`), `created_at`. **Kein Autor.**
  - **`shouldBeSearchable()`:** nicht ausgeblendet, nicht gelöscht, Thema gelistet.
  - **Meilisearch:** Index `forum_posts`; filterbar `forum_id`, sortierbar `created_at`.
  - **`ForumSearch::search(string $term, ?User $viewer, int $page): LengthAwarePaginator`:**
    - Begriff normalisiert wie `GroupedSearch::normalize()`.
    - Filter `forum_id IN [sichtbare Foren]`, serverseitig gebaut, nie aus der Anfrage.
    - Jeder Treffer wird gegen die Datenbank geprüft (`visibleTo`).
    - Ein Fehler der Suchmaschine führt zu `SearchUnavailable` und einem Hinweis auf der Seite.

**Regeln:**
- Treffer zeigen Thementitel, Forum, Datum und Auszug und verlinken auf den Permalink. 20 pro Seite.
- **Sitemap:**
  - `/forum`, alle Foren mit Zugriff `All` und alle gelisteten Themen in solchen Foren (`lastmod` = `last_posted_at`).
  - Keine Moderations-, Such- oder Abo-Seiten, keine Profile.
  - Lesen per `lazyById`.
- `ForumThread::searchableAs`, Anonymisierung und Autoren spielen für die Suche keine Rolle, weil der Index keine Autoren enthält.

- [ ] **Step 1: Failing Tests** (Scout-Treiber `collection` wie in den bestehenden Suchtests):
  - Ein Treffer in einem `All`-Forum wird gefunden.
  - Ein Treffer in einem `Moderators`-Forum wird für Gäste nicht gefunden, für den Moderator schon.
  - Ein ausgeblendeter Beitrag wird nicht gefunden. Nach dem Einblenden wird er gefunden.
  - Der Suchindex-Datensatz enthält keinen Nickname.
  - Sitemap: enthält ein öffentliches Thema, kein Thema aus einem `Admins`-Forum und kein zusammengeführtes Thema.
  - Suchbegriff mit Filtersyntax (`forum_id = 3`) wird als Text behandelt.
- [ ] **Step 2:** Test → FAIL.
- [ ] **Step 3:** Implementieren.
- [ ] **Step 4:** Test → PASS. Browser: `/forum/suche?q=…` `assertAccessible()` hell und dunkel, 375 px. `timeout 600 ddev composer check`.
- [ ] **Step 5: Commit** – „Forum: Suche und Sitemap“

### Task 12: Alte Forum-URLs und Anonymisierung

**Files:**
- Create: `app/Forum/Legacy/LegacyForumUrl.php`, `app/Forum/Actions/AnonymizeOwnPosts.php`, `app/Forum/Listeners/HandleMemberAnonymized.php`
- Modify:
  - `app/Routing/RedirectResolver.php` (neuer Schritt nach `legacyProfile`)
  - `config/stvc.php` (Kommentar zu `community`)
  - `app/Livewire/Account/AccountSettings.php` (Abschnitt „Meine Forenbeiträge anonymisieren“)
  - `app/Providers/AppServiceProvider.php` bzw. Event-Discovery
- Test: `tests/Feature/Forum/LegacyForumUrlTest.php`, `tests/Feature/Forum/ForumAnonymizeTest.php`

**Interfaces:**
- Produces: **`LegacyForumUrl::resolve(string $path, array $query): ?string`** liefert das Ziel. Unter `/community/forum/` ist das Ergebnis nie null: Der Fallback ist `/forum`.

**Regeln:**
- **Alte URLs:**
  - `forumid-{N}[-zeitraum-{z}-seite-{P}].stvc` und `themen.php?forumid=N[&seite=P]` → 301 auf das sichtbare Forum N, sonst 302 auf `/forum`. Die Seite wird umgerechnet: `ceil(((P-1)·20+1)/30)`.
  - `themaid-{N}[-seite-{M}][-ergebnisanzeigen].stvc` und `beitraege.php?themaid=N[&seite=M]`:
    - 301 auf `finalTarget()->url($seite)` mit `$seite = ceil(((M-1)·10+1)/20)`.
    - Unbekannt oder nicht öffentlich → 302 auf `/forum`.
  - `beitragid-{N}.stvc` und `beitragid.php?beitragid=N` (Parametername im Altcode prüfen) → 301 auf `/forum/beitrag/{N}`.
  - Alle übrigen Pfade unter `/community/forum/` (Index, Favoriten, Suche, 24 Stunden, Feeds, Aktionen) → 302 auf `/forum`.
  - Sowohl `.stvc` als auch `.php`; ohne Unterschied der Gross- und Kleinschreibung im Dateinamen.
  - Nicht öffentliche Ziele gelten als unbekannt: Die Weiterleitung verrät nicht, dass es das Thema gibt.
- **Eigene Beiträge anonymisieren** (`/konto/einstellungen`):
  - Nur für `isVerifiedMember()`. Bestätigung mit Passwort.
  - Setzt `author_hidden` = true an allen bisherigen Beiträgen und `locally_modified_at`. Ebenso `forum_threads.author_hidden` an den eigenen Themen, damit Themenlisten „Anonymes Mitglied“ zeigen.
  - Text im Dialog: Der Schritt lässt sich nicht rückgängig machen. Zitate in Beiträgen anderer Mitglieder bleiben unverändert.
  - Protokoll `posts-anonymized` (Log `forum`, nur IDs).
  - Neue Beiträge danach erscheinen wieder unter dem Nickname.
- **`MemberAnonymized`** (Konto gelöscht):
  - Löscht Abos, Lesemarkierungen, offene Meldungen des Kontos und Moderatorzuordnungen.
  - Beiträge bleiben und zeigen „Ehemaliges Mitglied“ (Task 1).
  - Der Listener läuft in der Transaktion von `AnonymizeMember`.

- [ ] **Step 1: Failing Tests**

  `LegacyForumUrlTest`:
  - `/community/forum/themaid-12-seite-3.stvc` → 301 auf `/forum/thema/12-{slug}?page=2`.
  - `/community/forum/themaid-12.stvc` eines zusammengeführten Themas → 301 aufs Ziel.
  - `beitragid-500.stvc` → 301 auf `/forum/beitrag/500`.
  - `forumid-3-zeitraum-alle-seite-2.stvc` → 301 auf das Forum.
  - Ein Thema in einem `Admins`-Forum → 302 auf `/forum`, genau wie eine unbekannte ID.
  - `/community/forum/favoriten.stvc` → 302 `/forum`.
  - `/community/forum/beitraege.php?themaid=12&seite=3` → wie die `.stvc`-Form.
  - Ein anderer Community-Pfad (`/community/chat.php`) verhält sich unverändert.

  `ForumAnonymizeTest`:
  - Nach dem Anonymisieren steht der Nickname in keinem Beitrag und keiner Themenliste im HTML, auch nicht als Profil-Link.
  - Ein danach geschriebener Beitrag zeigt den Nickname.
  - Falsches Passwort → nichts geändert.
  - Konto löschen → Abos und Lesemarkierungen weg, Beiträge mit „Ehemaliges Mitglied“.
  - Scheitert der Listener, wird die Anonymisierung zurückgerollt (vorhandenes Muster aus 2a).
- [ ] **Step 2:** Test → FAIL.
- [ ] **Step 3:** Implementieren.
- [ ] **Step 4:** Test → PASS. `timeout 600 ddev composer check`.
- [ ] **Step 5: Commit** – „Forum: Weiterleitung alter Adressen und Anonymisierung der eigenen Beiträge“

### Task 13: Abnahme mit echten Daten und Übergabe

**Files:**
- Create: `docs/superpowers/notes/2026-12-13-phase2b-uebergaben.md`
- Modify: `README.md` (Abschnitt „Community: Forum“: Altdaten laden, Import, Suche indexieren, Moderation, Rechte)

- [ ] **Step 1:** Alte Forendatenbank laden: `timeout 900 ddev import-db --database=legacy_stvcforum --file=DATEN/legacy/mysql/stvcforum.sql`. `.env` lokal: `LEGACY_FORUM_DB_DATABASE=legacy_stvcforum` (nicht committen). Vorher `timeout 300 ddev exec php artisan migrate --force` (nie `migrate:fresh`).
- [ ] **Step 2:** `timeout 3600 ddev exec php artisan stvc:import forum_structure forum_threads forum_posts forum_subscriptions warnings` (Syntax im Befehl nachlesen). Laufzeit notieren. Erwartet:
  - 9 Kategorien, 45 Foren, 2'886 Themen (eines ohne Beiträge übersprungen).
  - 383'053 Beiträge (8 verwaist).
  - Abos höchstens 1'595.
  - Verwarnungen 94 minus übersprungene.
  - Zugriff: Forum 37 `Moderators`, Forum 36 und 41 `Admins`.
- [ ] **Step 3:** Zweiter Lauf: 0 angelegt, 0 aktualisiert.
- [ ] **Step 4:** Suche indexieren: `timeout 3600 ddev exec php artisan scout:sync-index-settings`, dann `scout:import "App\Models\ForumPost"`. Eine Stichprobe suchen.
- [ ] **Step 5: Stichproben der Darstellung**
  - Je 20 zufällige Beiträge aus 2005, 2010 und 2018 im Browser gegen die Altdarstellung prüfen (Altcode-Logik, kein Live-Vergleich nötig).
  - Ausserdem Beiträge mit tief verschachtelten Zitaten, Spoiler, Windows-1252-Bytes, Smileys und `beitragid`-Links.
  - Abweichungen beheben oder als Ruling festhalten.
  - Per SQL prüfen: Kein gespeicherter `body` enthält `{f}`, `{zt}`, `&lt;fett&gt;`, `<script` oder `style=`. Übrig gebliebene Codes nur zählen.
- [ ] **Step 6: Browser** (`https://stvc.ddev.site`), hell und dunkel, 1280 und 375 px:
  - Übersicht, grösstes Forum, längstes Thema (erste und letzte Seite), Permalink, Suche, Abos, Meldeliste, Thema anlegen und antworten mit einem erfundenen Testkonto.
  - Moderationsaktionen an Testthemen: zusammenfügen, verschieben, schliessen.
  - Danach die Testinhalte entfernen.
  - Antwortzeiten der grossen Seiten notieren.
  - Mails nur über Mailpit an `@example.test`.
- [ ] **Step 7:** Alte URLs stichprobenweise: je 5 `themaid`, `beitragid` und `forumid` mit `curl -I`.
- [ ] **Step 8:** Übergaben-Notiz für 2c und 2d, ohne Personendaten:
  - Events `ForumPostCreated` und `ForumPostDeleted`, `ForumThread::effectivePointsPerPost()`, `MemberWarning`.
  - `polls_allowed`; Altumfragen (42 an Themen) und Themenbewertungen (`themen.bewertungen`) sind nicht importiert und gehören zu 2c.
  - Zahlen der Abnahme, offene Punkte, Rulings.
- [ ] **Step 9:** `timeout 600 ddev composer check` grün. **Commit** – „Abnahme Phase 2b mit echten Daten“.
