# Phase 1c – Frontend: Entscheidungen

Stand: 2026-12-02. Ergänzt den freigegebenen Phase-1-Spec (`2026-12-01-stvc-relaunch-phase1-design.md`, v. a. §5.1, 5.2, 5.6, 5.7, 5.8) und die Übergaben aus 1a und 1b (`docs/superpowers/notes/2026-12-01-phase1a-uebergaben.md`, `docs/superpowers/notes/2026-12-02-phase1b-uebergaben.md`). Der Spec bleibt bindend; dieses Dokument legt fest, was er offen lässt.

## Absicht

Plan 1c baut die komplette öffentliche Seite für Phase 1: alles, was Besucher lesen können, auf Basis der importierten Inhalte und des Claude-Design-Entwurfs (`DATEN/stvc-new-design/`, eine Idee, nicht pixelgenau). Danach folgt in 1d nur noch der Livegang. Ziel ist eine Seite, die alte Fans wiedererkennen und die neue Besucher gerne lesen: schnell, gut lesbar, barrierefrei, mit funktionierenden alten Links.

## Vom Auftraggeber entschieden

- Umsetzen ohne weitere Rückfragen; Entscheidungen hier festhalten.
- **Schriften lokal laden** (keine Google Fonts, kein externer Schriftserver).

## Meine Calls (korrigierbar)

### Darstellung

- **Blade-Komponenten + Tailwind CSS 4**, Design-Tokens aus dem Entwurf (CSS-Variablen für hell/dunkel: `--bg`, `--surface`, `--text`, `--accent` `#FF9900`, `--gold` usw.) als Tailwind-Theme. Livewire nur wo nötig (Suche mit Live-Ergebnissen, Magazin-Filter).
- **Schriften:** Barlow (400/500/600/700) und Barlow Condensed (600/700), OFL-lizenziert, als WOFF2 über npm (`@fontsource/…`) von Vite gebündelt und von der eigenen Domain ausgeliefert. `font-display: swap`.
- **Hell-/Dunkelmodus** wie im Entwurf: `data-theme` am `<html>`, Wahl in `localStorage` (`stvc-theme`), sonst `prefers-color-scheme`; kleines Inline-Skript im `<head>` gegen Aufblitzen.
- **Keine Drittanbieter-Ressourcen** (keine CDNs, keine Tracker, keine eingebetteten externen Inhalte).
- Seiten, die der Entwurf nicht zeigt (Magazin-Übersicht, Charakter, Suche, Autor, Intern-Seiten, 404), werden aus dessen Bausteinen abgeleitet.

### Startseite (Phase 1, ohne Community)

- Aufmacher: neuester veröffentlichter Artikel mit Bild (wie „Tod einer Legende“ im Entwurf).
- Aktuelle News (Liste), neueste Rezension/Focus, Einstieg in die Serien (Star Trek und Weitere Sci-Fi als Kacheln), Archiv-Teaser.
- **Community-Kasten:** „Die Community kehrt zurück“ – kurzer Text, dass Forum und Profile in einer nächsten Ausbaustufe zurückkommen, mit Link auf die schreibgeschützte Altseite (Adresse konfigurierbar, `config('stvc.legacy_site_url')`, ohne Wert wird der Link ausgeblendet).
- **Entfallen aus dem Entwurf:** TV-Guide, Umfrage („Beste SciFi“), Spenden („Geldschenkung“, „Unterstützen“). Kein Spendenaufruf, bis es dafür einen echten Weg gibt.
- Die Entwurfsseiten Brücke, Quartier und Community gehören zu Phase 2–4 und werden nicht gebaut; die Hauptnavigation zeigt in Phase 1 keinen Community-Eintrag ausser dem Kasten bzw. einem Teaser.

### Inhalte und Daten

- **URLs exakt nach `App\Routing\ContentUrl`** (Vertrag aus 1b); Routen bedienen genau diese Pfade.
- **Weiterleitungen** als Fallback vor dem 404: `Redirect::normalizePath()`, zusätzlich Pfad + nur bekannte Parameter (`id`, `ressortnummer`, `rubriknummer`). Zielprüfung auf `/(?![/\\])` verschärfen (offene Weiterleitung, Übergabe 1a).
- **Unveröffentlichte Ziele** (Weiterleitung oder direkter Aufruf): 404. Ausnahme Weiterleitungen: zeigt das Ziel auf einen unveröffentlichten Inhalt, wird auf die passende Übersichtsseite weitergeleitet (302), damit alte Links nie auf 404 landen.
- **Artikel ohne Titelbild** (u. a. ~200 News, die früher eine Ersatzgrafik nach Thema hatten): gestalteter Platzhalter aus CSS/SVG mit Rubrik bzw. Serie, keine kopierten Altgrafiken.
- **Bilder:** Medialibrary-Varianten (`thumb`, `card`, `hero`) mit `srcset`, `loading="lazy"`; GIFs ohne Varianten → Original (`getAvailableUrl()`/Fallback). Alt-Texte aus Bildunterschrift bzw. Titel.
- **Rezensionen:** Gesamtnote 0–10; Teilwertungen mit ihrer Skala anzeigen (Film 0–5, Spiel 0–4).
- **Kommentare** bleiben unsichtbar (Phase 2).
- **Plain-Text-Felder** immer escaped ausgeben (`{{ }}`); Rich-Text nur aus den bereinigten Feldern.
- **Intern-Seiten:** Impressum, Datenschutz und Kontakt als neues, im Backend pflegbares Modell „Seite“ (Titel, Slug, Rich-Text, veröffentlicht ja/nein; Filament-Ressource nur für Chefredaktion/Admin). Inhalte nicht im Code; der Seeder legt leere Entwürfe an, die Texte liefert der Betreiber. **Kontakt** ohne Formular (keine Formulare in Phase 1), Text mit Kontaktweg pflegbar. **Team** wird aus den Autoren mit öffentlichem Profil erzeugt.
- **Vorschau** für die Redaktion im echten Layout, mit `<meta name="referrer" content="no-referrer">` und `noindex`.

### Suche, SEO, Qualität

- **Suche** über Episoden, Magazin, Archiv und Charaktere (Meilisearch über Scout), Ergebnisseite nach Typ gruppiert, nur veröffentlichte Inhalte.
- **SEO:** Titel/Beschreibung, Canonical, Open Graph, `sitemap.xml` (nur Veröffentlichtes), strukturierte Daten (Article, TVEpisode, BreadcrumbList), Brotkrumen sichtbar.
- **Barrierefreiheit WCAG 2.1 AA:** Pest-Browser-Tests mit Barrierefreiheits-Prüfung für jeden Seitentyp in hell und dunkel, in der CI als eigener Pflicht-Job (`browser`, Ruleset ergänzen). Tastaturbedienung, sichtbarer Fokus, Kontraste beider Modi geprüft.
- **Performance:** serverseitig gerendert, nur nötiges JS; Abfragen ohne N+1 (Tests mit Abfrage-Zählung auf Listen).

## Nicht-Ziele

- Community-Funktionen, Kommentare anzeigen oder schreiben, Registrierung, Formulare.
- Livegang, Server, Altseite unter `alt.stvc.de`, Domain-Weiterleitungen (Plan 1d).
- Neue Redaktionsfunktionen im Backend ausser dem Modell „Seite“ und der Vorschau.

## Dem Umsetzenden überlassen

- Komponentenschnitt, Controller-Aufteilung, Caching-Strategie.
- Exakte Abstände und Typografie, solange sie dem Entwurf folgen und AA erfüllen.
- Pagination-Grössen, Sortierungen, Leerzustände.
