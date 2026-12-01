# Phase 1a – Übergaben an die Folgepläne

Stand nach Abschluss von Plan 1a (Branch `relaunch/phase1`, 218 Tests grün).
Diese Punkte sind bewusst nicht in 1a gelöst und müssen in den genannten Plänen berücksichtigt werden.

## Plan 1b – Import

- **Nur über Eloquent schreiben.** `DB::table()`, `insert()`, `upsert()` umgehen den HTML-Cast (`SanitizedHtml`), die Slug-Erzeugung und die Bereinigung der Legacy-Zuordnung beim Löschen.
- **Veröffentlichungsfelder per `forceFill`** (status, published_at, created_by …) setzen, *bevor* gespeichert wird – sonst bekommt jeder Artikel `slug_year` = aktuelles Jahr.
- **Plain-Text-Felder** (`lead`, `synopsis`, `summary`, `guest_stars`, ArchiveSection `description`, `Comment.body`) werden nicht bereinigt: Alt-HTML/Entities beim Import selbst dekodieren bzw. entfernen.
- **Kommentare zu Medien:** `Media` hat kein `HasLegacyId` – Zuordnungsstrategie festlegen (z. B. `legacy_ids`-Eintrag mit `model_type=media` oder Custom Property).
- **US-Quoten `rank`** ist `unsignedInteger` – prüfen, ob alle Altwerte passen.
- **`Redirect::normalizePath`** dekodiert vor dem Aufteilen (`%3F`, `%26`, `%23` werden zu Trennzeichen) – gegen echte Alt-URLs testen.
- **Animierte GIFs** verlieren in den WebP-Varianten die Animation (Original bleibt) – entscheiden, ob GIFs von Konvertierungen ausgenommen werden.
- **Medien-Disk in Produktion** (`MEDIA_DISK`, `storage:link`) vor dem Import festlegen.
- Status-Code von Weiterleitungen ist nur im Formular auf 301/302 beschränkt – Import muss das selbst einhalten.

## Plan 1c – Frontend

- Weiterleitungs-Auswertung pro Request muss `Redirect::normalizePath` verwenden.
- Weiterleitungsziel-Regex akzeptiert noch `/\evil.example` – auf `/(?![/\\])` verschärfen, sobald Weiterleitungen ausgeliefert werden.
- Plain-Text-Felder immer mit `{{ }}` ausgeben; Review-Teilwertungen (`scores`) sind unvalidierte Strings.
- Vorschau: echtes Layout, `<meta name="referrer" content="no-referrer">`.
- Sortierung Serien ohne Tiebreaker, `Series::characters()` ungeordnet.
- Änderungen an Pivot-Beziehungen (Serienbezug) indizieren nicht neu.
- `GuardedDelete` prüft pro Tabellenzeile mit `exists()` (N+1); `SeriesTable` `counts('episodes', 'seasons')` – zweites Argument wird ignoriert.

## Plan 1d – Livegang

- PHP `upload_max_filesize`/`post_max_size` und nginx `client_max_body_size` ≥ 50 MB.
- Echter Mailer (`MAIL_*`) – `stvc:team-member` verschickt den Passwort-Link per Mail; Link läuft nach 60 Minuten ab.
- Queue-Worker (Redis) und Scheduler (`stvc:publish-scheduled`) müssen laufen; `SCOUT_QUEUE=true`.
- Mutagen-Ignore für `DATEN/` ergänzen, falls lokal Mutagen genutzt wird.

## Phase 2 – Mitglieder

- Öffentliches Kommentarformular: explizite Feldliste (Comment hat `created_at`, `is_imported`, `is_hidden` fillable für den Import).
- Benutzer-/Rollenverwaltung im Backend fehlt (nur CLI `stvc:team-member`); E-Mail-Eindeutigkeit ist case-sensitiv.
- Kommentare gelöschter Artikel/Episoden bleiben verwaist (kein FK).
