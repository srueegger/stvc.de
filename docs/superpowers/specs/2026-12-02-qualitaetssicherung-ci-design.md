# Qualitätssicherung und CI – Design (kurz)

Stand: 2026-12-02, vor Plan 1c (Frontend).

## Absicht

Das Relaunch-Projekt wird gross und soll von Anfang an professionell abgesichert sein: Jede Änderung wird automatisch geprüft, bevor sie in `main` landet, statt sich auf lokale Disziplin zu verlassen. Aktuell entwickelt eine Person (Samuel), Arbeit läuft über Pull Requests. Das Repo ist seit heute öffentlich (vorher Historie auf Dumps, Zugangsdaten und Personendaten geprüft: sauber).

## Ziele

- Jeder PR gegen `main` durchläuft dieselben Prüfungen: Formatierung, statische Analyse, Tests, Sicherheits-Audit der Abhängigkeiten, Frontend-Build.
- `main` ist geschützt: Merge nur über PR und nur mit grünen Prüfungen.
- Lokal lassen sich exakt dieselben Prüfungen mit einem Befehl ausführen.
- Abhängigkeiten bleiben aktuell (automatische Update-PRs).

## Nicht-Ziele

- Browser-Tests und Barrierefreiheits-Prüfung: kommen als erste Aufgabe in Plan 1c, sobald Seiten existieren.
- Deployment/CD: gehört zu Plan 1d (Server noch nicht festgelegt).
- Testabdeckungs-Schwelle, Mutationstests, Rector, Lighthouse.
- Pflicht-Review (eine Person kann den eigenen PR nicht freigeben).

## Anti-Ziele

- Eine CI, die so langsam oder wacklig ist, dass man sie umgeht.
- Eine Analyse-Baseline, die bestehende Fehler dauerhaft versteckt.

## Vorgehensweisen

- **A) Feste Prüfungen für jeden PR, Browser-Tests mit dem Frontend – gewählt.** Setzt jetzt alle Leitplanken, die schon etwas prüfen können; Browser-Tests kommen mit den ersten Seiten.
- B) Alles sofort (zusätzlich Browser-Tests, Abdeckungs-Schwelle, Rector, Mutationstests, Lighthouse): viel Vorab-Aufwand, prüft teils Seiten, die es noch nicht gibt.
- C) Nur Pest und Pint in der CI: zu wenig für das Ziel; Typfehler und unsichere Pakete blieben unentdeckt.

## Entscheidungen

Vom Nutzer entschieden: Weg A; Repo öffentlich.

Meine Calls (korrigierbar):

- **GitHub Actions**, ein Workflow `ci.yml`, ausgelöst bei Pull Requests und Pushes auf `main`; laufende Läufe desselben Branches werden bei neuem Push abgebrochen.
- **Jobs (parallel):**
  - `lint`: Pint im Prüfmodus (`pint --test`).
  - `analyse`: Larastan (PHPStan für Laravel), **Stufe 6**, ohne Baseline – bestehende Funde werden behoben. Wo eine Regel bei Filament/Eloquent nachweislich falsch anschlägt, gezielte Ignore-Einträge mit Begründung, keine Pauschal-Ausnahmen.
  - `test`: Pest gegen einen MariaDB-11.4-Service (wie ddev), PHP 8.4. Verbindungsdaten per Umgebungsvariablen (`DB_HOST=127.0.0.1` usw.), `phpunit.xml` bleibt für ddev unverändert, sofern die Variablen ohne `force` gesetzt sind. Redis und Meilisearch sind für die Tests nicht nötig (Tests nutzen `array`/`collection`/`sync`).
  - `audit`: `composer audit` und `npm audit --audit-level=high`.
  - `build`: `npm ci && npm run build` (Node LTS).
  - Composer- und npm-Caches, damit die CI schnell bleibt (Ziel: unter 5 Minuten).
- **Regelsatz für `main`** (GitHub-Ruleset, per `gh api` angelegt): Änderungen nur per PR, alle CI-Jobs müssen grün sein, kein Force-Push, kein Löschen. Keine Pflicht-Reviews. Merge-Commits bleiben erlaubt (bisherige Praxis).
- **Dependabot:** wöchentlich für Composer, npm und GitHub Actions; kleinere Updates gruppiert, damit nicht jede Woche viele Einzel-PRs entstehen.
- **PR-Vorlage** (`.github/pull_request_template.md`): Was/Warum, Tests, Hinweise; ohne KI-Hinweise (globale Regel).
- **Composer-Skripte** für lokal = CI: `composer lint`, `composer analyse`, `composer test`, `composer check` (alles zusammen); README-Abschnitt dazu.
- Pest läuft lokal weiter in ddev (`ddev composer check`).

## Dem Umsetzenden überlassen

- Exakte Action-Versionen, Cache-Schlüssel, Job-Namen (müssen zum Ruleset passen).
- Wie die Larastan-Funde behoben werden (Typen ergänzen statt ignorieren).
- Ob der `test`-Job die Tests parallelisiert, falls er zu langsam ist.
