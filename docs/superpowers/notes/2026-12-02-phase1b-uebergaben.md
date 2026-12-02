# Phase 1b – Übergaben an die Folgepläne

Stand nach Abschluss von Plan 1b (Import, Branch `relaunch/phase1b`, 424 Tests grün).
Ergebnis des Probelaufs: `docs/superpowers/notes/2026-12-01-import-probelauf.md`.

## Plan 1c – Frontend

- **URL-Vertrag:** `App\Routing\ContentUrl::for()` / `::overview()` ist verbindlich; Routen müssen exakt diese Pfade bedienen (Serie, Staffel/Episode, Film ohne Staffel, Charakter unter erster Serie, `/magazin/{news|kolumnen|rezensionen|specials}/{jahr}/{slug}`, `/archiv/…`, `/autoren/…`).
- **Weiterleitungs-Lookup pro Request:** `Redirect::normalizePath()` verwenden; zusätzlich Pfad + nur bekannte Parameter (`id`, `ressortnummer`, `rubriknummer`) probieren, damit z. B. `?ressortnummer=6&x=y` trifft. Fragmente (`#…`) werden bewusst verworfen.
- Weiterleitungen können auf **unveröffentlichte** Inhalte zeigen → Frontend entscheidet 404 vs. Übersichtsseite.
- **GIF-Medien haben keine Conversions** → `getAvailableUrl()` bzw. Fallback aufs Original statt `getUrl('thumb')`.
- **Rezensions-Teilwertungen** sind Ganzzahlen auf der Altskala (Film 0–5, Spiel 0–4); Gesamtnote 0–10. Skala im Template anzeigen.
- News haben (mangels Daten) **keinen Serienbezug** – nur Focus-Artikel. Serien-Zuordnung der News ist Redaktionsarbeit.
- Plain-Text-Felder immer mit `{{ }}` ausgeben.

## Plan 1d – Livegang

- `stvc:import` nur auf eine Datenbank **ohne Demo-Daten** (nur RoleSeeder + StructureSeeder, siehe README).
- **Migrationssemantik:** Der Import überschreibt Inhalte/Status aus den Altdaten. Nach Beginn der Redaktionsarbeit keinen vollständigen Lauf mehr; Teil-Läufe ergänzen `media` und `redirects` automatisch.
- Stale Weiterleitungen werden nie gelöscht; von Hand bearbeitete Weiterleitungen werden bei einem Lauf überschrieben.
- Legacy-Verbindung nutzt die App-Zugangsdaten; für den Produktionsimport optional einen Nur-Lese-Benutzer `LEGACY_DB_*` anlegen.
- Bild-Conversions laufen über die Queue (Worker nötig).

## Später / Phase 2

- Doppelte Helfer (forceFill/Status/Sync) in Article-, Review- und ArchiveImporter in einen gemeinsamen Trait ziehen.
- Testhygiene: `eval`-Testimporter in `ImportCommandTest` durch benannte Fixtures ersetzen.
- Kommentar-Nicknames (`legacy_nickname`) sind übernommen; ob Pseudonyme öffentlich gezeigt werden, entscheidet Phase 2 (importierte Kommentare sind bis dahin unsichtbar).
- Einleitungen der Jahresrückblick-Startseiten 2000/2001 wurden nicht übernommen (Startseiten bewusst übersprungen).
