# Phase 1a: Fundament, Inhaltsmodell, Redaktion – Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Eine lauffähige Laravel-Anwendung mit vollständigem Inhaltsmodell (Serien, Episoden, Magazin, Archiv …), Rollen und Redaktions-Workflow sowie einem Filament-Backend, in dem das Team alle Inhalte pflegen kann.

**Architecture:** Eine Laravel-Anwendung im Repo-Root. Domänenmodelle als Eloquent-Models unter `app/Models`, gemeinsame Veröffentlichungslogik als Trait + Enum + Service unter `app/Publishing`. Filament-Panel unter `/admin`. Frontend, Import und Weiterleitungs-Auswertung sind **nicht** Teil dieses Plans (Pläne 1b–1d), aber das Modell enthält alles, was sie brauchen.

**Tech Stack:** PHP (von aktuellem Laravel geforderte Version, lokal 8.6 vorhanden), Laravel (aktuell), Filament (aktuell), MariaDB 11.4 LTS, Redis, Meilisearch, Pest, Laravel Pint, ddev, spatie/laravel-permission, spatie/laravel-medialibrary, spatie/laravel-activitylog, laravel/scout.

**Spec:** `docs/superpowers/specs/2026-12-01-stvc-relaunch-phase1-design.md`

**Folgepläne (nach 1a zu schreiben):**
- 1b Import (`stvc:import …`, Dekodierung, Medien, Redirect-Befüllung, Import-Bericht) – Spec 5.5, 5.6 (Befüllung)
- 1c Frontend & URLs (Blade/Livewire-Seiten aus dem Design-Entwurf, Suche, Redirect-Auswertung, Sitemap, strukturierte Daten) – Spec 5.2, 5.6, 5.7
- 1d Altseite read-only & Livegang (alt.stvc.de isoliert, Domains, Impressum/Datenschutz) – Spec 5.6a, 5.8

## Global Constraints

- Datenbank: MariaDB, Zeichensatz `utf8mb4`, Kollation `utf8mb4_unicode_ci`.
- App-Sprache `de`, Zeitzone `Europe/Berlin` (meine Entscheidung; Altdaten sind Unix-Timestamps).
- Code-Bezeichner Englisch, UI-Texte im Backend Deutsch.
- Keine Serie, Rubrik, Kategorie oder Universum fest im Code: alles redaktionell pflegbar (Anti-Ziel Spec §2).
- Inhalte liegen ausschliesslich in der Datenbank, keine generierten Dateien.
- `DATEN/` ist in `.gitignore` und wird nie committet; kein Code referenziert Pfade darin fest (Import-Pfade kommen in 1b per Konfiguration).
- Rollen genau: `admin`, `chefredaktion`, `redakteur`.
- Veröffentlichungsstatus genau: `draft`, `in_review`, `scheduled`, `published`, `archived`.
- Artikeltypen genau: `news`, `focus`, `review`, `special`.
- Slugs mit deutscher Transliteration (`ä→ae`, `ö→oe`, `ü→ue`, `ß→ss`), via `Str::slug($value, '-', 'de')`.
- Commit-Messages ohne jeden Hinweis auf KI/Claude, kein Co-Authored-By.

## Review Focus

1. **Umlaute/Sonderzeichen in Titeln** („Der Fürsorger, Teil 1“, „Das nächste Jahrhundert“, „'Star Trek'-Filme“) → saubere Slugs `der-fuersorger-teil-1`, `das-naechste-jahrhundert`, `star-trek-filme`. Test in Task 2.
2. **Gleiche Titel** (zwei Episoden „Unimatrix Zero“ in verschiedenen Serien; zwei News mit identischem Titel im selben Jahr) → Slugs eindeutig im jeweiligen Gültigkeitsbereich, kein DB-Fehler. Tests in Task 2 und 4.
3. **Redakteur versucht, fremde oder eigene Inhalte direkt zu veröffentlichen** → abgelehnt; nur Einreichen erlaubt. Tests in Task 5 und 9.
4. **Geplante Veröffentlichung mit Zeitpunkt in der Vergangenheit** → wird sofort `published`, nicht als „geplant“ hängen gelassen. Test in Task 5.
5. **Importierte Kommentare und unveröffentlichte Inhalte** dürfen über keinen öffentlichen Query-Scope sichtbar werden (`published()` liefert sie nicht, `Comment::visible()` liefert importierte nicht). Tests in Task 4 und 6.

---

### Task 1: Projekt-Grundgerüst (ddev, Laravel, Pest, Dienste)

**Files:**
- Create: `.ddev/config.yaml`, `.ddev/docker-compose.redis.yaml` (bzw. Add-on), Laravel-Skelett im Repo-Root, `phpunit.xml`, `tests/Pest.php`, `tests/Feature/SmokeTest.php`
- Modify: `.gitignore` (Laravel-Einträge ergänzen, `DATEN/` und `.DS_Store` bleiben)

**Interfaces:**
- Produces: lauffähiges `ddev artisan`, `ddev exec ./vendor/bin/pest`; DB-Verbindung `mariadb` (Default), Redis für Cache/Queue, Meilisearch erreichbar unter `MEILISEARCH_HOST`.

- [ ] **Step 1:** `ddev config --project-type=laravel --docroot=public --database=mariadb:11.4` mit der von aktuellem Laravel geforderten PHP-Version; Add-ons `ddev/ddev-redis` und `ddev/ddev-meilisearch` installieren; `ddev start`.
- [ ] **Step 2:** Laravel per `ddev composer create-project laravel/laravel` ins Projekt (vorhandene `docs/`, `.gitignore` erhalten). Pest als Test-Framework, Pint als Formatter. `.env`: `APP_LOCALE=de`, `APP_TIMEZONE=Europe/Berlin` (in `config/app.php` übernehmen), `CACHE_STORE=redis`, `QUEUE_CONNECTION=redis`, `SCOUT_DRIVER=meilisearch`.
- [ ] **Step 3: Failing Test** `tests/Feature/SmokeTest.php`:

```php
it('uses utf8mb4 for the database', function () {
    $row = DB::selectOne("SELECT @@character_set_database AS cs");
    expect($row->cs)->toBe('utf8mb4');
});

it('runs in german locale and berlin timezone', function () {
    expect(app()->getLocale())->toBe('de')
        ->and(config('app.timezone'))->toBe('Europe/Berlin');
});
```
Tests laufen gegen eine eigene Test-Datenbank in MariaDB (nicht SQLite), damit Kollation/Volltext identisch sind.
- [ ] **Step 4:** `ddev exec ./vendor/bin/pest` → PASS (ggf. DB-Charset in `config/database.php` und ddev-DB anpassen, bis es grün ist).
- [ ] **Step 5: Commit** – `git commit -m "Laravel-Grundgerüst mit ddev, MariaDB, Redis, Meilisearch und Pest"`

### Task 2: Serien-Modell (Universe, Series, Season, Episode)

**Files:**
- Create: `app/Models/{Universe,Series,Season,Episode}.php`, `app/Enums/SeriesType.php`, `app/Support/HasScopedSlug.php`, Migrations, Factories
- Test: `tests/Feature/Models/SeriesModelTest.php`, `tests/Unit/HasScopedSlugTest.php`

**Interfaces:**
- Produces:
  - `SeriesType` enum: `Series = 'series'`, `FilmSeries = 'film_series'`
  - `Universe`: `name`, `slug` (unique), `sort`; `hasMany series()`
  - `Series`: `universe_id`, `title`, `short_title` (z. B. „VOY“), `slug` (unique global), `type: SeriesType`, `year_start`, `year_end` (nullable), `description` (HTML, nullable), `sort`, `is_visible: bool`; `belongsTo universe()`, `hasMany seasons()`, `hasMany episodes()`, `belongsToMany characters()` (Task 3); Scope `visible()`, Default-Sortierung über `sort`.
  - `Season`: `series_id`, `number` (unique je Serie), `title` (nullable), `description` (nullable); `hasMany episodes()`.
  - `Episode`: `series_id`, `season_id` (nullable – Filmreihen haben keine Staffeln, meine Entscheidung), `number_in_season` (nullable), `number_overall`, `title`, `original_title`, `slug` (unique je Serie), `synopsis` (Kurzinhalt), `content`, `critique`, `verdict` (Fazit), `rating` (decimal 3,1, nullable), `director`, `story_by`, `written_by`, `guest_stars` (Text), `aired_de` / `aired_us` (date, nullable) + Publishing-Felder aus Task 5.
  - Trait `HasScopedSlug`: Methode `slugScope(): array` (Spaltennamen, innerhalb derer der Slug eindeutig ist), generiert beim `creating` aus `slugSource(): string`; bei Kollision Suffix `-2`, `-3` …; Slug wird bei späterer Titeländerung **nicht** automatisch geändert (stabile URLs).

- [ ] **Step 1: Failing Tests**

```php
it('transliterates german umlauts in slugs', function () {
    $e = Episode::factory()->create(['title' => 'Der Fürsorger, Teil 1']);
    expect($e->slug)->toBe('der-fuersorger-teil-1');
    expect(Series::factory()->create(['title' => "'Star Trek'-Filme"])->slug)->toBe('star-trek-filme');
});

it('keeps episode slugs unique per series only', function () {
    [$voy, $ent] = Series::factory()->count(2)->create();
    $a = Episode::factory()->for($voy)->create(['title' => 'Unimatrix Zero']);
    $b = Episode::factory()->for($voy)->create(['title' => 'Unimatrix Zero']);
    $c = Episode::factory()->for($ent)->create(['title' => 'Unimatrix Zero']);
    expect([$a->slug, $b->slug, $c->slug])->toBe(['unimatrix-zero', 'unimatrix-zero-2', 'unimatrix-zero']);
});

it('does not change the slug when the title changes', function () {
    $e = Episode::factory()->create(['title' => 'Alt']);
    $e->update(['title' => 'Neu']);
    expect($e->fresh()->slug)->toBe('alt');
});

it('allows film series episodes without season', function () {
    $films = Series::factory()->create(['type' => SeriesType::FilmSeries]);
    $film = Episode::factory()->for($films)->create(['season_id' => null, 'number_overall' => 10]);
    expect($film->season)->toBeNull();
});

it('lists only visible series in sort order', function () {
    Series::factory()->create(['title' => 'B', 'sort' => 2]);
    Series::factory()->create(['title' => 'A', 'sort' => 1]);
    Series::factory()->create(['title' => 'Versteckt', 'is_visible' => false]);
    expect(Series::visible()->pluck('title')->all())->toBe(['A', 'B']);
});
```
- [ ] **Step 2:** Pest laufen lassen → FAIL (Klassen fehlen).
- [ ] **Step 3:** Migrations, Models, Enum, Trait und Factories implementieren. Unique-Indizes: `series.slug`; `seasons(series_id, number)`; `episodes(series_id, slug)`.
- [ ] **Step 4:** Pest → PASS.
- [ ] **Step 5: Commit** – `"Serien, Staffeln, Episoden und Universen als Modelle"`

### Task 3: Quoten und Charaktere

**Files:**
- Create: `app/Models/{EpisodeViewership,Character}.php`, `app/Enums/Market.php`, Migrations (inkl. Pivot `character_series`), Factories
- Test: `tests/Feature/Models/ViewershipAndCharacterTest.php`

**Interfaces:**
- Consumes: `Episode`, `Series` (Task 2), `HasScopedSlug`
- Produces:
  - `Market` enum: `DE = 'de'`, `US = 'us'`
  - `EpisodeViewership`: `episode_id`, `market: Market`, `aired_on` (date, nullable), `viewers` (unsigned int, nullable), `share` (decimal 5,2, nullable), `viewers_14_49` / `share_14_49` (nullable, DE), `rating` / `rating_share` / `rank` / `overnight_rating` / `overnight_share` (nullable, US), `note` (nullable). `Episode::viewerships(): HasMany`.
  - `Character`: `name`, `slug` (unique global), `actor_name`, `summary`, `biography_character`, `biography_actor`, `rank`, `birth_date_text` (Freitext, Trek-Daten sind keine echten Daten), `birth_place`, `actor_birth_date` (date, nullable), `actor_birth_place`, `sort` + Publishing-Felder (Task 5). `belongsToMany series()`.

- [ ] **Step 1: Failing Tests** – Episode mit je einer DE- und US-Quote: `$episode->viewerships()->where('market', Market::DE)->first()->viewers` ist der gespeicherte Wert; zwei Einträge gleichen Markts für dieselbe Episode sind erlaubt (Wiederholungen). Charakter kann mehreren Serien angehören (`$char->series()->attach([$voy->id, $tng->id])` → `count() === 2`).
- [ ] **Step 2:** Pest → FAIL.
- [ ] **Step 3:** Implementieren.
- [ ] **Step 4:** Pest → PASS.
- [ ] **Step 5: Commit** – `"Quoten und Charaktere"`

### Task 4: Magazin (Author, Tag, Article, ArticleSeries, ReviewSubject)

**Files:**
- Create: `app/Models/{Author,Tag,Article,ArticleSeries,ReviewSubject}.php`, `app/Enums/{ArticleType,ReviewSubjectType}.php`, Migrations (Pivots `article_author`, `article_series_link` für Serienbezug, `article_tag`), Factories
- Test: `tests/Feature/Models/ArticleModelTest.php`

**Interfaces:**
- Consumes: `Series`, `HasScopedSlug`, Publishing (Task 5 – Task 4 legt die Spalten schon an: `status`, `published_at`, `submitted_at`, `reviewed_by`)
- Produces:
  - `ArticleType`: `News='news'`, `Focus='focus'`, `Review='review'`, `Special='special'`
  - `ReviewSubjectType`: `Book='book'`, `Film='film'`, `Game='game'`
  - `Author`: `name`, `slug`, `bio` (nullable), `user_id` (nullable), `is_public_profile: bool` (Default `false`), `is_anonymized: bool` (Default `false`); Accessor `display_name` → bei `is_anonymized` „Ehemaliges Redaktionsmitglied“, sonst `name`. `belongsToMany articles()`.
  - `Tag`: `name`, `slug` (unique).
  - `ArticleSeries` (Focus-Serien): `title`, `slug`, `description`.
  - `Article`: `type: ArticleType`, `kicker` (Schlagzeile, nullable), `title`, `slug` (unique je `type` + Jahr von `published_at`, Fallback `created_at`), `lead` (Einleitung), `body` (HTML), `source_name`, `source_url` (nullable), `article_series_id` + `part_number` (nullable), `views` (unsigned int, Default 0) + Publishing-Felder. Relationen: `authors()`, `tags()`, `series()` (Bezug zu TV-Serien), `articleSeries()`, `reviewSubject(): HasOne`.
  - `ReviewSubject`: `article_id`, `type: ReviewSubjectType`, `title`, `details` (JSON: z. B. `isbn`, `publisher`, `pages`, `year`, `country`, `runtime`, `developer`, `platform`), `scores` (JSON: Teilwertung → Zahl, z. B. `{"action":4,"spannung":5}`), `overall_score` (decimal 3,1, nullable).

- [ ] **Step 1: Failing Tests**

```php
it('scopes article slugs by type and year', function () {
    $a = Article::factory()->news()->published('2003-05-01')->create(['title' => 'Neuer Trailer']);
    $b = Article::factory()->news()->published('2003-09-01')->create(['title' => 'Neuer Trailer']);
    $c = Article::factory()->news()->published('2004-01-01')->create(['title' => 'Neuer Trailer']);
    expect([$a->slug, $b->slug, $c->slug])->toBe(['neuer-trailer', 'neuer-trailer-2', 'neuer-trailer']);
});

it('shows anonymized authors without name', function () {
    $author = Author::factory()->create(['name' => 'Max Muster', 'is_anonymized' => true]);
    expect($author->display_name)->toBe('Ehemaliges Redaktionsmitglied');
});

it('links articles to tv series and tags', function () {
    $voy = Series::factory()->create();
    $article = Article::factory()->create();
    $article->series()->attach($voy);
    $article->tags()->attach(Tag::factory()->create(['name' => 'Kate Mulgrew']));
    expect($voy->articles()->count())->toBe(1)->and($article->tags->first()->slug)->toBe('kate-mulgrew');
});

it('stores review subjects with scores', function () {
    $review = Article::factory()->review()->create();
    $review->reviewSubject()->create(['type' => ReviewSubjectType::Film, 'title' => 'Nemesis', 'scores' => ['action' => 4], 'overall_score' => 3.5]);
    expect($review->reviewSubject->scores['action'])->toBe(4);
});
```
Dazu `Series::articles(): BelongsToMany` ergänzen.
- [ ] **Step 2:** Pest → FAIL.
- [ ] **Step 3:** Implementieren (`HasScopedSlug::slugScope()` für Article liefert Typ + Jahr; das Jahr als gespeicherte Spalte `slug_year` (smallint), damit ein Unique-Index `(type, slug_year, slug)` möglich ist).
- [ ] **Step 4:** Pest → PASS.
- [ ] **Step 5: Commit** – `"Magazin: Artikel, Autoren, Tags, Rezensionen"`

### Task 5: Veröffentlichungs-Workflow

**Files:**
- Create: `app/Publishing/{PublicationStatus.php,HasPublication.php,PublicationWorkflow.php,InvalidTransition.php}`, `app/Console/Commands/PublishScheduled.php`, Migration, die Publishing-Spalten zu `episodes`, `characters` ergänzt (Articles hat sie aus Task 4; `archive_pages` bekommt sie in Task 6)
- Modify: `routes/console.php` (Schedule `everyMinute`)
- Test: `tests/Feature/Publishing/PublicationWorkflowTest.php`

**Interfaces:**
- Consumes: `Article`, `Episode`, `Character` (Task 2–4)
- Produces (Benutzer): spatie/laravel-permission wird hier installiert; `User` bekommt `HasRoles`; `UserFactory::withRole(string $role)` legt die Rolle per `Role::findOrCreate` an und weist sie zu. Rollen-Checks über `$user->hasAnyRole([...])`.
- Produces:
  - `PublicationStatus` enum: `Draft`, `InReview`, `Scheduled`, `Published`, `Archived` (Werte siehe Global Constraints), mit `label(): string` (Deutsch: Entwurf, Zur Prüfung, Geplant, Veröffentlicht, Archiviert).
  - Trait `HasPublication` (für Article, Episode, Character, ArchivePage): Spalten `status`, `published_at` (datetime, nullable), `submitted_at`, `reviewed_by` (user_id, nullable), `created_by` (user_id); Scope `published()` = `status = published AND published_at <= now()`.
  - `PublicationWorkflow` (Service, per Container):
    - `submit(Model $item, User $by): void` – `draft → in_review`; erlaubt für Ersteller (`created_by`) oder `chefredaktion`/`admin`.
    - `reject(Model $item, User $by): void` – `in_review → draft`; nur `chefredaktion`/`admin`.
    - `publish(Model $item, User $by, ?CarbonInterface $at = null): void` – aus `draft` oder `in_review`; nur `chefredaktion`/`admin`. `$at` in der Zukunft → `scheduled`, sonst (null oder Vergangenheit/jetzt) → `published` mit `published_at = $at ?? now()`.
    - `archive(Model $item, User $by): void` – `published → archived`; nur `chefredaktion`/`admin`.
    - Ungültige Übergänge oder fehlende Rechte → `InvalidTransition` (Exception).
    - Jede Aktion schreibt einen Activity-Log-Eintrag (spatie/laravel-activitylog, Log-Name `publication`).
  - Factory-Trait `Database\Factories\Concerns\HasPublicationStates` mit States `draft()`, `inReview()`, `published(?string $at = null)`; genutzt von Article-, Episode-, Character- und (Task 6) ArchivePage-Factory. Task 4 legt `news()`/`review()` in der ArticleFactory an und eine vorläufige `published($at)`, die hier in den Trait wandert.
  - Command `stvc:publish-scheduled`: setzt alle `scheduled` mit `published_at <= now()` auf `published`.

- [ ] **Step 1: Failing Tests**

```php
it('lets a redakteur submit but not publish', function () {
    $r = User::factory()->withRole('redakteur')->create();
    $a = Article::factory()->draft()->create(['created_by' => $r->id]);
    app(PublicationWorkflow::class)->submit($a, $r);
    expect($a->fresh()->status)->toBe(PublicationStatus::InReview);
    expect(fn () => app(PublicationWorkflow::class)->publish($a, $r))->toThrow(InvalidTransition::class);
});

it('forbids a redakteur to submit someone elses draft', function () {
    $a = Article::factory()->draft()->create();
    expect(fn () => app(PublicationWorkflow::class)->submit($a, User::factory()->withRole('redakteur')->create()))
        ->toThrow(InvalidTransition::class);
});

it('schedules future publication and publishes past dates immediately', function () {
    $chef = User::factory()->withRole('chefredaktion')->create();
    $future = Article::factory()->inReview()->create();
    $past = Article::factory()->inReview()->create();
    app(PublicationWorkflow::class)->publish($future, $chef, now()->addDay());
    app(PublicationWorkflow::class)->publish($past, $chef, now()->subHour());
    expect($future->fresh()->status)->toBe(PublicationStatus::Scheduled)
        ->and($past->fresh()->status)->toBe(PublicationStatus::Published);
});

it('publishes due scheduled items via command', function () {
    $a = Article::factory()->create(['status' => PublicationStatus::Scheduled, 'published_at' => now()->subMinute()]);
    $this->artisan('stvc:publish-scheduled')->assertSuccessful();
    expect($a->fresh()->status)->toBe(PublicationStatus::Published);
});

it('never returns unpublished or future items in published scope', function () {
    Article::factory()->draft()->create();
    Article::factory()->create(['status' => PublicationStatus::Scheduled, 'published_at' => now()->addDay()]);
    Article::factory()->create(['status' => PublicationStatus::Archived]);
    $live = Article::factory()->published()->create();
    expect(Article::published()->pluck('id')->all())->toBe([$live->id]);
});

it('logs every transition', function () {
    $chef = User::factory()->withRole('chefredaktion')->create();
    $a = Article::factory()->inReview()->create();
    app(PublicationWorkflow::class)->publish($a, $chef);
    expect(Activity::inLog('publication')->where('subject_id', $a->id)->count())->toBe(1);
});
```
- [ ] **Step 2:** Pest → FAIL.
- [ ] **Step 3:** Implementieren; spatie/laravel-permission und spatie/laravel-activitylog installieren (Rollen-Seeding folgt in Task 7, hier per Factory-State).
- [ ] **Step 4:** Pest → PASS.
- [ ] **Step 5: Commit** – `"Redaktions-Workflow mit geplanter Veröffentlichung"`

### Task 6: Archivseiten, Kommentare, Weiterleitungen, Legacy-Mapping

**Files:**
- Create: `app/Models/{ArchiveSection,ArchivePage,Comment,Redirect,LegacyId}.php`, `app/Support/HasLegacyId.php`, Migrations, Factories
- Test: `tests/Feature/Models/ArchiveCommentRedirectTest.php`

**Interfaces:**
- Consumes: `HasPublication`, `HasScopedSlug`
- Produces:
  - `ArchiveSection`: `title`, `slug`, `description`, `sort` (z. B. Technikcenter, Jahresrückblicke, Kochrezepte, STVC-Geschichte – Daten, nicht Code).
  - `ArchivePage`: `archive_section_id`, `title`, `slug` (unique je Section), `body` (HTML), `sort` + Publishing.
  - `Comment`: `commentable` (morph: Article, Episode, Media), `user_id` (nullable), `legacy_nickname` (nullable), `legacy_user_id` (nullable), `body`, `created_at`, `is_imported: bool`, `is_hidden: bool`, `deleted_at` (SoftDeletes, für Löschung auf Wunsch). **Keine** Spalten für E-Mail oder IP. Scope `visible()` = `is_hidden = false AND is_imported = false` (Phase 2 lockert das bewusst).
  - `Redirect`: `from_path` (string, unique, normalisiert: kleingeschrieben, ohne Host, Query-Parameter alphabetisch sortiert), `to_url`, `status_code` (301|302), `hits` (unsigned int), `last_hit_at`. Static `Redirect::normalizePath(string $pathWithQuery): string`.
  - `LegacyId`: `source` (z. B. `stvcwebsite.struktur_17`), `legacy_id` (string), `model` (morph) – unique `(source, legacy_id)`. Trait `HasLegacyId` mit `static findByLegacy(string $source, string|int $id): ?static` und `assignLegacyId(string $source, string|int $id): void`.

- [ ] **Step 1: Failing Tests** – importierter Kommentar ist nicht in `Comment::visible()`; Spalten `email` und `ip` existieren nicht (`Schema::hasColumn('comments','ip')` ist `false`); `Redirect::normalizePath('/rubriken.stvc?rubriknummer=9&X=1')` liefert `'/rubriken.stvc?rubriknummer=9&x=1'` und `'/Artikel/News/news_1037203414.php'` → `'/artikel/news/news_1037203414.php'`; `Article::findByLegacy('stvcwebsite.struktur_17', 4711)` findet den Artikel nach `assignLegacyId`; doppelte Zuordnung `(source, legacy_id)` wirft eine `UniqueConstraintViolationException`.
- [ ] **Step 2:** Pest → FAIL.
- [ ] **Step 3:** Implementieren; `HasLegacyId` auf Series, Season, Episode, Character, Author, Article, ArticleSeries, ArchivePage, Comment.
- [ ] **Step 4:** Pest → PASS.
- [ ] **Step 5: Commit** – `"Archivseiten, Kommentare, Weiterleitungen und Legacy-Zuordnung"`

### Task 7: Benutzer, Rollen und Backend-Zugang

**Files:**
- Modify: `app/Models/User.php`
- Create: `database/seeders/RoleSeeder.php`, `app/Console/Commands/CreateTeamMember.php`, Migration (`users.nickname` unique, nullable bis Phase 2)
- Test: `tests/Feature/Auth/PanelAccessTest.php`

**Interfaces:**
- Produces:
  - Rollen `admin`, `chefredaktion`, `redakteur` (Seeder, idempotent).
  - `User implements FilamentUser`: `canAccessPanel(Panel $panel): bool` → `true` genau dann, wenn der User eine der drei Rollen hat.
  - Command `stvc:team-member {email} {name} {--role=redakteur}` legt Teammitglied an und verschickt einen Passwort-Setzen-Link (kein Passwort im Terminal).
  - Kein öffentlicher Registrierungs-Endpunkt.

- [ ] **Step 1: Failing Tests** – User ohne Rolle bekommt auf `/admin` 403; Redakteur bekommt 200; `/register` liefert 404; `stvc:team-member test@example.test Test --role=chefredaktion` legt User mit Rolle an und versendet `ResetPassword`-Notification (`Notification::fake()`).
- [ ] **Step 2:** Pest → FAIL (Panel existiert noch nicht → in dieser Task Filament installieren und `AdminPanelProvider` mit Pfad `admin`, Login, Passwort-Reset, Profilseite anlegen).
- [ ] **Step 3:** Implementieren.
- [ ] **Step 4:** Pest → PASS.
- [ ] **Step 5: Commit** – `"Teamzugang zum Filament-Backend mit Rollen"`

### Task 8: Medienbibliothek

**Files:**
- Create: `app/Support/HasStvcMedia.php`, `config/media-library.php` (veröffentlicht)
- Modify: Models Series, Episode, Character, Article, ArchivePage, Author
- Test: `tests/Feature/Media/MediaConversionsTest.php`

**Interfaces:**
- Produces: Trait `HasStvcMedia` (implementiert `HasMedia`). Collections: `cover` (single file) auf allen sechs Modellen; `gallery` auf Episode, Series, Character, ArchivePage; `attachments` (PDF, DOC, ZIP) auf ArchivePage. Conversions (WebP, nicht gequeued im Test, gequeued in Produktion): `thumb` 320 px Breite, `card` 640 px, `hero` 1600 px. Akzeptierte Bildtypen: `image/jpeg`, `image/png`, `image/gif`, `image/webp`.

- [ ] **Step 1: Failing Tests** – Upload eines Test-JPEG (`UploadedFile::fake()->image('a.jpg', 2000, 1000)`) in `cover` einer Episode erzeugt Conversions `thumb`, `card`, `hero` (`$media->hasGeneratedConversion('card')`) mit Breite 640 bzw. `hero` 1600; Upload einer `.exe` in `gallery` wird abgelehnt; GIF wird akzeptiert (alte Seite hat 342 GIFs).
- [ ] **Step 2:** Pest → FAIL.
- [ ] **Step 3:** Implementieren.
- [ ] **Step 4:** Pest → PASS.
- [ ] **Step 5: Commit** – `"Medienbibliothek mit Bildgrössen"`

### Task 9: Filament – Serien, Episoden, Charaktere

**Files:**
- Create: `app/Filament/Resources/{UniverseResource,SeriesResource,EpisodeResource,CharacterResource}` (+ Pages), `SeriesResource\RelationManagers\{SeasonsRelationManager,EpisodesRelationManager}`, `EpisodeResource\RelationManagers\ViewershipsRelationManager`, `app/Filament/Actions/PublicationActions.php`, `app/Policies/{SeriesPolicy,EpisodePolicy,CharacterPolicy}.php`
- Test: `tests/Feature/Filament/SeriesEpisodeResourceTest.php`

**Interfaces:**
- Consumes: Modelle Task 2/3, `PublicationWorkflow` (Task 5), `HasStvcMedia` (Task 8)
- Produces: `PublicationActions::make(): array` – Filament-Aktionen „Einreichen“, „Zurückweisen“, „Veröffentlichen“ (mit optionalem Datum/Zeit), „Archivieren“; jede ruft `PublicationWorkflow` und ist nur sichtbar, wenn der Übergang für den aktuellen User erlaubt ist. Wiederverwendet in Task 10.
- Rechte: Universen und Serien anlegen/ändern nur `chefredaktion`/`admin`; Episoden und Charaktere bearbeiten alle drei Rollen (Redakteur nur Entwürfe/eigene Einreichungen, nicht veröffentlichte Inhalte anderer).
- Episodenformular: Tabs „Grunddaten“ (Serie, Staffel, Nummern, Titel, Originaltitel, Ausstrahlung), „Review“ (Kurzinhalt, Inhalt, Kritik, Fazit, Note 0–10 in 0.5-Schritten), „Stab“ (Regie, Story, Drehbuch, Gaststars), „Bilder“, „Quoten“ (Relation Manager). Liste filterbar nach Serie, Staffel, Status.

- [ ] **Step 1: Failing Tests** (Livewire-Testhelfer von Filament)

```php
it('lets chefredaktion create a series', function () {
    actingAs(User::factory()->withRole('chefredaktion')->create());
    livewire(CreateSeries::class)->fillForm([
        'universe_id' => Universe::factory()->create()->id,
        'title' => 'The Orville', 'short_title' => 'ORV', 'type' => 'series',
    ])->call('create')->assertHasNoFormErrors();
    expect(Series::where('slug', 'the-orville')->exists())->toBeTrue();
});

it('hides series creation from redakteure', function () {
    actingAs(User::factory()->withRole('redakteur')->create());
    $this->get(SeriesResource::getUrl('create'))->assertForbidden();
});

it('does not offer publish action to redakteure', function () {
    $r = User::factory()->withRole('redakteur')->create();
    actingAs($r);
    $episode = Episode::factory()->inReview()->create(['created_by' => $r->id]);
    livewire(EditEpisode::class, ['record' => $episode->getRouteKey()])->assertActionHidden('publish');
});

it('rejects a rating outside 0 to 10', function () {
    actingAs(User::factory()->withRole('chefredaktion')->create());
    livewire(EditEpisode::class, ['record' => Episode::factory()->create()->getRouteKey()])
        ->fillForm(['rating' => 11])->call('save')->assertHasFormErrors(['rating']);
});
```
- [ ] **Step 2:** Pest → FAIL.
- [ ] **Step 3:** Resources, Policies und Aktionen implementieren.
- [ ] **Step 4:** Pest → PASS.
- [ ] **Step 5: Commit** – `"Backend für Serien, Episoden und Charaktere"`

### Task 10: Filament – Magazin, Archiv, Autoren, Tags, Weiterleitungen

**Files:**
- Create: `app/Filament/Resources/{ArticleResource,ArticleSeriesResource,AuthorResource,TagResource,ArchiveSectionResource,ArchivePageResource,RedirectResource,CommentResource}` (+ Pages), `app/Policies/{ArticlePolicy,ArchivePagePolicy,AuthorPolicy,RedirectPolicy,CommentPolicy}.php`
- Test: `tests/Feature/Filament/ArticleResourceTest.php`, `tests/Feature/Filament/AdminResourcesTest.php`

**Interfaces:**
- Consumes: Modelle Task 4/6, `PublicationActions` (Task 9)
- Artikelformular: Typ, Schlagzeile, Titel, Einleitung, Body (Filament-Rich-Editor; erlaubtes HTML auf Absätze, Überschriften h2–h4, Listen, Links, Fett/Kursiv, Zitate, Bilder aus der Medienbibliothek begrenzt), Serienbezug (Mehrfachauswahl), Tags (Mehrfachauswahl mit Neuanlage), Autoren, Artikelserie + Teil, Quelle; bei Typ `review` zusätzlich Abschnitt „Rezensionsobjekt“ (Typ, Titel, Details, Teilwertungen als Key-Value, Gesamtnote). Liste filterbar nach Typ, Status, Serie, Autor; Standard-Sortierung `published_at` absteigend.
- Rechte: Redakteur sieht in der Artikelliste alle, bearbeitet aber nur eigene im Status `draft`; Weiterleitungen und Kommentare nur `admin`/`chefredaktion`; Autoren-Flags `is_public_profile` / `is_anonymized` nur `chefredaktion`/`admin`.
- Vorschau: Aktion „Vorschau“ öffnet eine signierte URL (`URL::temporarySignedRoute('preview.article', now()->addHour(), …)`); die Route ist in dieser Task ein schlichter Platzhalter, der Titel, Einleitung und Body rendert. Das echte Layout folgt in Plan 1c.

- [ ] **Step 1: Failing Tests** – Redakteur kann eigenen Entwurf speichern, aber nicht den Entwurf eines anderen bearbeiten (403); bei Typ `review` wird `reviewSubject` mitgespeichert; `<script>` im Body wird beim Speichern entfernt (gespeicherter Body enthält kein `<script`); Vorschau-URL ohne gültige Signatur → 403, mit Signatur → 200 und enthält den Titel auch für einen Entwurf; Redirect-Formular speichert `from_path` normalisiert (über `Redirect::normalizePath`); Redakteur bekommt auf `RedirectResource` 403.
- [ ] **Step 2:** Pest → FAIL.
- [ ] **Step 3:** Implementieren (HTML-Bereinigung beim Speichern über einen gemeinsamen `App\Support\HtmlSanitizer::clean(string $html): string`, auch von Plan 1b genutzt).
- [ ] **Step 4:** Pest → PASS.
- [ ] **Step 5: Commit** – `"Backend für Magazin, Archiv, Autoren und Weiterleitungen"`

### Task 11: Suche-Indizes und Redaktions-Dashboard

**Files:**
- Modify: `Episode`, `Article`, `ArchivePage`, `Character` (Scout `Searchable`)
- Create: `config/scout.php` (Meilisearch-Index-Settings), `app/Filament/Widgets/{InReviewWidget,ScheduledWidget,RecentChangesWidget}.php`
- Test: `tests/Feature/Search/SearchableTest.php`, `tests/Feature/Filament/DashboardTest.php`

**Interfaces:**
- Produces:
  - `shouldBeSearchable()` = `status === Published` (unveröffentlichte Inhalte nie im Index).
  - `toSearchableArray()` je Modell mit `id`, `type` (`episode|article|archive|character`), `title`, Text ohne HTML (`strip_tags`), `series_slugs` (array), `published_at` (Timestamp). Filterable: `type`, `series_slugs`; sortable: `published_at`. Indexname-Präfix aus `SCOUT_PREFIX`.
  - Dashboard: „Zur Prüfung“ (Liste `in_review` über alle Typen, nur `chefredaktion`/`admin`), „Geplant“ (`scheduled`, nach Datum), „Letzte Änderungen“ (Activity Log, 20 Einträge).

- [ ] **Step 1: Failing Tests** – mit Scout-Treiber `collection` im Test: Entwurf ist nicht `shouldBeSearchable`, veröffentlichter Artikel schon; `toSearchableArray()` enthält keinen HTML-Tag; Dashboard-Widget „Zur Prüfung“ zeigt einen eingereichten Artikel für Chefredaktion und ist für Redakteure nicht sichtbar.
- [ ] **Step 2:** Pest → FAIL.
- [ ] **Step 3:** Implementieren; `ddev artisan scout:sync-index-settings` dokumentieren in `README.md`.
- [ ] **Step 4:** Pest → PASS; zusätzlich manuell: `ddev artisan scout:import "App\Models\Article"` läuft ohne Fehler gegen Meilisearch.
- [ ] **Step 5: Commit** – `"Suchindizes und Redaktions-Dashboard"`

### Task 12: Seed-Daten und Abnahme

**Files:**
- Create: `database/seeders/StructureSeeder.php` (Universen „Star Trek“, „Weitere Sci-Fi“; Archiv-Sections Technikcenter, Jahresrückblicke, Kochrezepte, STVC-Geschichte), `database/seeders/DemoSeeder.php` (nur lokal: einige Serien, Episoden, Artikel in allen Status), `README.md` (Setup, Befehle, Rollen)
- Test: `tests/Feature/SeedersTest.php`

**Interfaces:**
- Produces: `StructureSeeder` ist idempotent (zweimal laufen → keine Duplikate) und legt **keine** Serien an (die kommen aus dem Import 1b oder von der Redaktion).

- [ ] **Step 1: Failing Test** – `StructureSeeder` zweimal ausführen → genau 2 Universen und 4 Archiv-Sections.
- [ ] **Step 2:** Pest → FAIL.
- [ ] **Step 3:** Implementieren.
- [ ] **Step 4:** Komplette Suite `ddev exec ./vendor/bin/pest` → PASS; `ddev exec ./vendor/bin/pint --test` → keine Abweichungen; manuelle Abnahme: mit Demo-Daten als Redakteur einen Artikel anlegen und einreichen, als Chefredaktion geplant veröffentlichen, `stvc:publish-scheduled` → veröffentlicht, im Activity Log sichtbar.
- [ ] **Step 5: Commit** – `"Strukturdaten, Demo-Daten und README"`
