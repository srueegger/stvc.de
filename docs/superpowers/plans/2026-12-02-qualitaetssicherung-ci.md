# Qualitätssicherung und CI – Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Jeder PR gegen `main` wird automatisch auf Formatierung, Typen, Tests, unsichere Pakete und Frontend-Build geprüft; `main` nimmt nur grüne PRs an.

**Architecture:** Larastan als neue statische Analyse, Composer-Skripte als gemeinsamer Einstieg für lokal und CI, ein GitHub-Actions-Workflow mit fünf parallelen Jobs, Dependabot, PR-Vorlage und ein GitHub-Ruleset für `main`, dessen Definition als JSON im Repo liegt.

**Tech Stack:** Laravel 13, PHP 8.4, Pest 4, Pint, Larastan 3 (PHPStan 2), MariaDB 11.4, Node LTS/Vite, GitHub Actions, Dependabot, `gh` CLI.

**Spec:** `docs/superpowers/specs/2026-12-02-qualitaetssicherung-ci-design.md`

## Global Constraints

- PHP **8.4** und MariaDB **11.4** in der CI (wie ddev).
- Larastan **Stufe 6**, **keine Baseline**. Ignore-Einträge nur einzeln, mit Begründungskommentar, nur für nachweislich falsche Funde.
- Job-Namen exakt: `lint`, `analyse`, `test`, `audit`, `build` – das Ruleset (Task 5) verlangt genau diese Status-Checks.
- `phpunit.xml` bleibt für ddev funktionsfähig; CI überschreibt nur per Umgebungsvariablen (keine `force`-Einträge für DB-Verbindung hinzufügen).
- `DATEN/` wird nie committet und nie analysiert. Analyse-Pfade: `app`, `config`, `database`, `routes`.
- Commit-Messages, PR-Texte und Vorlagen ohne jeden Hinweis auf KI/Claude.
- Lokal laufen alle PHP-Befehle über ddev (`ddev composer …`, `ddev exec …`).

## Review Focus

1. **Die CI muss bei Verstössen wirklich rot werden** – eine bewusst falsch formatierte Datei, ein Typfehler, ein fehlschlagender Test müssen den jeweiligen Job scheitern lassen (Task 3, Schritt „Gegenprobe“).
2. **Test-Datenbank in der CI braucht `utf8mb4` / `utf8mb4_unicode_ci`** – `tests/Feature/SmokeTest.php` prüft das; der MariaDB-Service muss so starten (Task 3).
3. **Fehlender App-Key / `.env` in der CI** – ohne `APP_KEY` scheitern Tests mit Verschlüsselung/Sessions; CI legt `.env` aus `.env.example` an und erzeugt den Key (Task 3).
4. **Ruleset sperrt sich selbst aus**, wenn ein verlangter Check-Name nicht exakt einem Job entspricht – PRs wären nie mergebar. Nach dem Anlegen mit einem echten PR prüfen (Task 5).
5. **ddev-Workflow bleibt intakt** – `ddev composer check` muss nach allen Änderungen lokal grün sein (Tasks 2 und 3).

---

### Task 1: Larastan Stufe 6 einführen und Funde beheben

**Files:**
- Modify: `composer.json`, `composer.lock` (dev: `larastan/larastan`)
- Create: `phpstan.neon`
- Modify: Dateien unter `app/`, `config/`, `database/`, `routes/` je nach Fund

**Interfaces:**
- Produces: `vendor/bin/phpstan analyse` ohne Argumente nutzt `phpstan.neon` (Stufe 6, Pfade `app`, `config`, `database`, `routes`, `memory_limit` per CLI-Option in Task 2).

- [ ] **Step 1:** `ddev composer require --dev larastan/larastan` (Version, die PHPStan 2 und Laravel 13 unterstützt).
- [ ] **Step 2:** `phpstan.neon` anlegen: `includes: vendor/larastan/larastan/extension.neon`, `level: 6`, `paths: [app, config, database, routes]`, kein `baseline`.
- [ ] **Step 3:** Ersten Lauf ausführen: `ddev exec vendor/bin/phpstan analyse --memory-limit=1G` → Erwartet: Fehlerliste (Ausgangslage, Anzahl im Report notieren).
- [ ] **Step 4:** Funde beheben – bevorzugt durch präzise Typen (Rückgabetypen, `@return`/`@param`-Generics wie `HasMany<Episode, $this>`, `array<string, mixed>`), nicht durch Ignorieren. Verhalten des Codes darf sich nicht ändern. Nachweislich falsche Funde (z. B. Filament-Magie) einzeln unter `ignoreErrors` mit `identifier`, `path` und Kommentar warum.
- [ ] **Step 5:** `ddev exec vendor/bin/phpstan analyse --memory-limit=1G` → Erwartet: `[OK] No errors`.
- [ ] **Step 6:** `ddev exec ./vendor/bin/pest` → Erwartet: alle Tests grün (aktuell 424), Anzahl unverändert. `ddev exec ./vendor/bin/pint --test` → grün.
- [ ] **Step 7:** Commit: `git commit -m "Statische Analyse mit Larastan (Stufe 6) und behobene Funde"`

### Task 2: Composer-Skripte für lokal = CI

**Files:**
- Modify: `composer.json` (`scripts`), `README.md` (Abschnitt „Qualitätsprüfungen“ nach „Wichtige Befehle“)

**Interfaces:**
- Consumes: `phpstan.neon` aus Task 1.
- Produces: `composer lint` (`pint --test`), `composer analyse` (`phpstan analyse --memory-limit=1G`), `composer test` (bestehendes Skript bleibt: `config:clear` dann `php artisan test`; nur so ändern, dass Zusatzargumente weiter durchgereicht werden), `composer check` (lint, analyse, test nacheinander, bricht beim ersten Fehler ab). `composer audit` ist eingebaut und wird nicht überschrieben. Task 3 ruft diese Skripte auf.

- [ ] **Step 1:** Skripte in `composer.json` ergänzen; `Process`-Timeout für `test` und `analyse` aufheben (`@putenv COMPOSER_PROCESS_TIMEOUT=0` oder `"process-timeout": 0` in `config`).
- [ ] **Step 2:** `ddev composer check` → Erwartet: Pint grün, `[OK] No errors`, alle Tests grün, Exit-Code 0.
- [ ] **Step 3:** Gegenprobe lokal: in einer beliebigen Datei unter `app/` ein überflüssiges Leerzeichen einfügen, `ddev composer lint` → Exit-Code ≠ 0; Änderung zurücknehmen.
- [ ] **Step 4:** README-Abschnitt „Qualitätsprüfungen“: die vier Befehle (mit `ddev` davor) in einem Block, ein Satz, dass die CI dieselben Prüfungen ausführt und `main` nur grüne PRs annimmt.
- [ ] **Step 5:** Commit: `git commit -m "Composer-Skripte für Qualitätsprüfungen"`

### Task 3: GitHub-Actions-Workflow

**Files:**
- Create: `.github/workflows/ci.yml`

**Interfaces:**
- Consumes: Composer-Skripte aus Task 2.
- Produces: Workflow `CI` mit den Jobs `lint`, `analyse`, `test`, `audit`, `build` (Job-IDs **und** `name:` identisch, damit die Check-Namen exakt so heissen).

- [ ] **Step 1:** `ci.yml` anlegen:
  - Auslöser: `pull_request` (alle Branches) und `push` auf `main`.
  - `concurrency`: Gruppe pro Workflow + Ref, `cancel-in-progress: true`.
  - `permissions: contents: read`.
  - PHP-Jobs (`lint`, `analyse`, `test`, `audit`): `shivammathur/setup-php` mit PHP 8.4 und den Extensions, die das Projekt braucht (u. a. `pdo_mysql`, `gd` oder `imagick` wie in ddev, `intl`, `exif`, `redis` nicht nötig), Composer-Cache, `composer install --no-interaction --prefer-dist`.
  - `lint`: `composer lint`. `analyse`: `composer analyse`. `audit`: `composer audit` und danach `npm ci && npm audit --audit-level=high`.
  - `test`: Service `mariadb:11.4` mit `MARIADB_DATABASE=test`, `MARIADB_USER=db`, `MARIADB_PASSWORD=db`, `MARIADB_ROOT_PASSWORD=root`, Startoptionen `--character-set-server=utf8mb4 --collation-server=utf8mb4_unicode_ci`, Health-Check, Port 3306. Job-Umgebung `DB_HOST=127.0.0.1`, `DB_PORT=3306`. Vor den Tests `cp .env.example .env && php artisan key:generate`. Dann `composer test`.
  - `build`: `actions/setup-node` (LTS, npm-Cache), `npm ci && npm run build`.
  - Actions auf feste Hauptversionen pinnen (`@v4` usw.).
- [ ] **Step 2:** Lokal prüfen, ob `phpunit.xml` die CI-Variablen übernimmt: `ddev exec env DB_HOST=db ./vendor/bin/pest --filter=SmokeTest` → grün (Beleg, dass `<env>` ohne `force` überschreibbar ist).
- [ ] **Step 3:** Commit: `git commit -m "CI-Workflow mit Formatierung, Analyse, Tests, Audit und Build"`, dann Branch pushen und PR gegen `main` öffnen (`gh pr create --base main`, Titel „Qualitätssicherung und CI“, Text nach der PR-Vorlage aus Task 4, falls schon vorhanden, sonst kurz Was/Warum/Tests).
- [ ] **Step 4:** `gh pr checks --watch` → Erwartet: `lint`, `analyse`, `test`, `audit`, `build` alle `pass`; Gesamtdauer notieren (Ziel < 5 Minuten).
- [ ] **Step 5: Gegenprobe** auf einem Wegwerf-Branch `ci/gegenprobe` (von diesem Branch): eine Datei falsch formatieren, einen Typfehler einbauen (z. B. falscher Rückgabetyp) und einen Test auf `false` setzen; pushen, als Draft-PR öffnen, `gh pr checks --watch` → Erwartet: `lint`, `analyse`, `test` `fail`, `audit` und `build` `pass`. Danach Draft-PR schliessen und Branch remote und lokal löschen.

### Task 4: Dependabot und PR-Vorlage

**Files:**
- Create: `.github/dependabot.yml`, `.github/pull_request_template.md`

- [ ] **Step 1:** `dependabot.yml`: Ökosysteme `composer`, `npm`, `github-actions`, jeweils `interval: weekly`, Wochentag Montag, Zeitzone `Europe/Berlin`; je Ökosystem eine Gruppe für `minor` und `patch`, Major-Updates einzeln; `open-pull-requests-limit: 5`.
- [ ] **Step 2:** PR-Vorlage auf Deutsch: Abschnitte „Was“, „Warum“, „Tests“ (Checkliste: `ddev composer check` grün, neue/angepasste Tests), „Hinweise für Review“. Kein KI-Hinweis.
- [ ] **Step 3:** Validieren: YAML parsen (`ddev exec php -r 'var_dump(is_array(yaml_parse_file(".github/dependabot.yml")));'` oder `python3 -c 'import yaml,sys; yaml.safe_load(open(".github/dependabot.yml"))'`) → kein Fehler. Dependabot liest die Datei erst nach dem Merge auf `main`; die endgültige Prüfung (keine Konfigurationsfehler unter Insights → Dependency graph → Dependabot) gehört in die Abschlussmeldung als offener Punkt nach dem Merge.
- [ ] **Step 4:** Commit: `git commit -m "Dependabot und PR-Vorlage"` und pushen.

### Task 5: Ruleset für `main`

**Files:**
- Create: `.github/rulesets/main.json` (Definition, versioniert), README-Satz unter „Qualitätsprüfungen“, wie sie angewendet wird

**Interfaces:**
- Consumes: Check-Namen aus Task 3.

- [ ] **Step 1:** `main.json` als Body für `POST /repos/{owner}/{repo}/rulesets`: `name: "main"`, `target: "branch"`, `enforcement: "active"`, `conditions.ref_name.include: ["~DEFAULT_BRANCH"]`, Regeln `deletion`, `non_fast_forward`, `pull_request` (`required_approving_review_count: 0`, erlaubte Merge-Methoden `merge`, `squash`, `rebase`), `required_status_checks` mit `lint`, `analyse`, `test`, `audit`, `build` (`strict_required_status_checks_policy: false`). Keine `bypass_actors`.
- [ ] **Step 2:** Anwenden: `gh api -X POST repos/srueegger/stvc.de/rulesets --input .github/rulesets/main.json` → Erwartet: JSON mit `id` und `enforcement: "active"`.
- [ ] **Step 3:** Prüfen: `gh api repos/srueegger/stvc.de/rules/branches/main --jq '.[].type' | sort` → enthält `deletion`, `non_fast_forward`, `pull_request`, `required_status_checks`.
- [ ] **Step 4:** Prüfen am offenen PR aus Task 3: `gh pr view --json mergeStateStatus,statusCheckRollup` → `mergeStateStatus` ist `CLEAN` (alle fünf Checks erkannt und grün). Ist er `BLOCKED` trotz grüner Checks, stimmen Check-Namen nicht – Ruleset korrigieren (`PUT …/rulesets/{id}`).
- [ ] **Step 5:** Commit: `git commit -m "Ruleset für main versioniert"` und pushen; Checks erneut grün abwarten.
