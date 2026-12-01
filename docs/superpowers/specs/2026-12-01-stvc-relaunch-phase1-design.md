# STVC Relaunch – Phase 1: Fundament, Inhalte, Redaktion

Stand: 2026-12-01 · Status: Entwurf zur Freigabe (nach Builder-Check überarbeitet)

## 1. Absicht

Das STVC (Star Trek Voyager Center, seit 2000) soll von Grund auf neu gebaut
werden und wieder eine **aktive Fan-Community** werden – mit Forum, Chat,
Profilen und Community-Spiel, betreut von einem **Redaktionsteam**, das wieder
News, Reviews und Artikel veröffentlicht. Die alten Inhalte und Mitglieder
werden übernommen. Schluss mit selbstgebautem PHP, Inhalten im Code und
generierten Dateien: ein Framework mit gutem Backend.

Dieses Dokument beschreibt **Phase 1**. Die Folgephasen sind unten skizziert
und bekommen je ein eigenes Design.

### Gesamtfahrplan

| Phase | Inhalt | Ergebnis |
|---|---|---|
| **1 Fundament & Inhalte** | Laravel + Filament, Inhaltsmodell, Redaktion, Import, neues Design, Weiterleitungen | stvc.de geht neu live (öffentlich lesbar, Login nur Team) |
| 2 Mitglieder & Forum | Accounts inkl. alte Nicknames, Passwort-Reset-Pflicht, Profile, Forum inkl. 383'000 Altbeiträge, Moderation, Punkte & Ränge, Artikelkommentare | Community wieder offen |
| 3 Chat | Echtzeit-Chat (Laravel Reverb) | |
| 4 Community-Spiel | Quartiere, Brücke als Navigation, danach ggf. Familien, Schiffsrat, Replikatoren, Lotto, Trekcards | |

## 2. Ziele, Nicht-Ziele, Anti-Ziele

**Ziele Phase 1**
- Alle wertvollen Altinhalte sind importiert, korrekt dekodiert und gut auffindbar.
- Die Redaktion kann Inhalte im Backend anlegen, prüfen lassen, planen und veröffentlichen.
- Jede alte URL leitet per 301 auf die passende neue Seite (SEO und Fremdlinks bleiben erhalten).
- Neues, responsives Design auf Basis des Claude-Design-Entwurfs (`DATEN/stvc-new-design/`).
- Das Modell ist von Anfang an für Phase 2–4 vorbereitet (Benutzer, Punkte, Kommentare), ohne diese schon zu bauen.

**Nicht-Ziele Phase 1**
- Öffentliche Registrierung, Mitgliederprofile, Forum, Chat, Spielfunktionen.
- Artikelkommentare schreiben (alte Kommentare werden importiert, aber erst in Phase 2 angezeigt, weil sie dann mit den übernommenen Mitglieder-Accounts verknüpft und moderiert werden können).
- Alte Downloads (Flash, Palm-Tools, MIDI, Desktop-Tools, Schriftarten), TV-Guide, Umfragen.

**Anti-Ziele** (wäre ein Misserfolg, selbst wenn es technisch läuft)
- Inhalte stehen wieder im Code oder in generierten Dateien statt in der Datenbank.
- Texte mit kaputten Umlauten, `%20` oder `&uuml;`-Resten.
- Alte Links landen auf 404.
- Struktur, in der eine neue Serie (z. B. The Orville) Programmieraufwand bedeutet.
- Private oder sensible Altdaten werden öffentlich.

## 3. Ausgangslage (Analyse des Backups)

Quelle: `DATEN/backup-11.30.2026_18-50-25_voyager-center.tar.gz` (cPanel-Backup, 4,9 GB).
Enthält Zugangsdaten und Mails – **darf nie ins Git-Repository** (`DATEN/` wird ignoriert).

- Code: ca. 7'300 PHP-Dateien, Eigenbau seit ca. 2002, `mysqli`, Framesets, Flash.
  Das alte Redaktionssystem generiert pro Artikel eine PHP-Datei (z. B. 2'751 × `artikel/news/news_<timestamp>.php`, 173 × `voyager/episodenguide/episode_<n>.php`).
- 8 MariaDB-Datenbanken, `latin1`, MyISAM. Texte sind **URL-kodiert und enthalten HTML-Entities** (z. B. `Der%20F%26uuml%3Brsorger`).
- Redaktions-Datenbank `stvcwebsite`: generisches Strukturmodell – `strukturen` definiert 21 Inhaltstypen, Daten in `struktur_1` … `struktur_21`, zugeordnet über `bereiche` (Ressorts) und `rubriken`.
- Hardcodierte Inhalte ohne Datenbank: `technikcenter/*.php`, `voyager/infos`, `enterprise/infos`, `serienguide/*/infos`, `dossiers/jahresrueckblicke` (teils `.doc`), `intern` (Impressum, Geschichte).
- Medien: `public_html/media` ca. 2 GB.

### Inhalte und Umgang in Phase 1

| Quelle | Menge | Ziel |
|---|---|---|
| `serien` | 7 | Serie |
| `episoden` | 806 (7 Serien) | Episode (Titel, Staffel, Nr., Kurzinhalt, Erstausstrahlung DE/US) |
| `struktur_3` Episodenguide | 795 | Episode: Inhalt, Kritik, Fazit, Note, Originaltitel, Regie, Story, Drehbuch, Gaststars |
| `struktur_8` / `struktur_9` Quoten DE/US | 797 / 461 | Episode: Quoten |
| `struktur_15` Episodenbilder | 248 | Episode: Galerie |
| `struktur_14` Promotion-Videos | 279 | Episode: Trailer/Medien (alte Formate prüfen, ggf. weglassen) |
| `struktur_7` Charakterguides, `struktur_19` Bilder der Crew | 17 / 34 | Charakter |
| `struktur_17` News | 2'729 (2002–2015) | Magazin: News |
| `struktur_5` Focuses, `struktur_6` Focusserien, `artikelserien` | 89 / 55 / 18 | Magazin: Focus/Kolumne (+ Artikelserie) |
| `struktur_2` Buch-, `struktur_4` Film-, `struktur_13` Spielrezensionen | 33 / 32 / 12 | Magazin: Rezension (Typ Buch/Film/Spiel) mit Wertungen |
| `struktur_11` Kochrezepte | 20 | Archiv: Rezept |
| `struktur_20` / `struktur_21` Wallpaper, Schiffsbilder | 72 / 243 | Galerie der Serie |
| `newsspecials` | 3 | Magazin: Special |
| `redakteure` | 78 | Autor (ohne Login) |
| `artikelkommentare`, `mediakommentare` | 2'819 / 874 | Kommentar (importiert, nicht angezeigt bis Phase 2) |
| Hardcodierte Seiten (Technikcenter, Infos, Jahresrückblicke, Intern) | ca. 30–60 Seiten, plus .doc | Archiv-Seite / Serien-Infoseite |
| `struktur_10/12/18`, Downloads, TV-Guide, `suchen` | – | nicht übernommen |
| Community-Datenbanken (`stvc`, `stvcforum`, `stvcchat`, …) | – | Phase 2 ff. |

## 4. Entscheidungen

### Approaches (gewählt: A)

- **A) Laravel + Filament, alles in einer Anwendung – gewählt.** Ein Login, ein Backend, ein Design; Brücke, Quartiere und Ränge lassen sich nur so sauber integrieren; PHP passt zum vorhandenen Setup (ddev). Preis: Forum und Chat werden selbst gebaut (Phase 2/3).
- B) CMS (z. B. Statamic) + Discourse per SSO. Ausgereiftes Forum inklusive Chat, aber zwei Systeme und Sprachen, schwer ins Design zu bringen, Gamification kaum integrierbar.
- C) Laravel/Filament + Flarum. Spart Forumsarbeit, aber zweites System mit eigener Benutzer- und Rechteverwaltung – genau die Bastelei, die vermieden werden soll.

Verworfen: WordPress + BuddyPress (Plugin-Flickwerk), JS-Frontend + Headless-Backend (zwei Technikwelten).

### Vom Auftraggeber entschieden

- Neubau von Grund auf, Daten werden übernommen.
- Forum und Community werden wiederbelebt (Forum, Chat, Profile …).
- Alte Passwörter (DES-`crypt`) werden nicht übernommen; Mitglieder setzen ihr Passwort neu.
- Es gibt ein Redaktionsteam → vollwertiger Redaktions-Workflow.
- Server/Hosting ist organisierbar (eigener Server, keine cPanel-Einschränkung).
- Nicht-Star-Trek-Serien (Farscape, künftig z. B. The Orville) bleiben sichtbar und gleichwertig; Serien sind beliebig erweiterbar.
- Technik: Laravel + Filament.

### Meine Vorschläge (bestätigt, sofern nicht widersprochen)

- Punkte und Ränge gehören zum Kern (Phase 2), Quartier und Brücke in Phase 4, übrige Spielfunktionen später.
- Private Nachrichten (95'000), Gästebücher und sensible Profildaten (Grösse, Gewicht, BMI, IP) werden **nicht** übernommen.
- stvc.de wird Hauptdomain, voyager-center.de leitet weiter.
- Die alte Seite läuft nach dem Livegang schreibgeschützt auf einer Unteradresse weiter (vom Auftraggeber entschieden, siehe 5.6a).

## 5. Design Phase 1

### 5.1 Stack

- **Laravel** (aktuelle Version), **Filament** (aktuelle Version) als Backend unter `/admin`.
- Frontend serverseitig gerendert: **Blade + Livewire**, Tailwind CSS; das Design aus dem Entwurf wird in Blade-Komponenten überführt.
- **MariaDB** (aktuelle LTS), `utf8mb4`.
- Suche: **Laravel Scout + Meilisearch**.
- Queues/Cache: Redis. Medien: spatie/laravel-medialibrary (Bildgrössen, WebP).
- Lokale Entwicklung: **ddev**.
- Laravel Reverb wird erst in Phase 3 aktiviert.

### 5.2 Informationsarchitektur

```
Startseite         Aktuelle News, Highlights, Episode/Review im Fokus, Community-Teaser
Serien & Filme
├─ Star Trek       TOS · TAS · TNG · DS9 · VOY · ENT · Filme · neue Serien
│                  (Discovery, Picard, Strange New Worlds, Lower Decks, Prodigy …)
└─ Weitere Sci-Fi  Farscape · später z. B. The Orville, Stargate, Babylon 5
   └─ Serie → Übersicht/Infos · Staffeln → Episode · Charaktere · Galerie
Magazin            News · Focuses & Kolumnen · Rezensionen · Specials
                   (Filter nach Typ, Serie, Tag)
Archiv             Technikcenter · Jahresrückblicke · Kochrezepte · STVC-Geschichte
Community          Platzhalter/Teaser (ab Phase 2)
Intern             Impressum, Datenschutz, Team, Kontakt
```

Suche über alles (Episoden, Magazin, Archiv).

### 5.3 Inhaltsmodell (Kern)

- **Universe**: Star Trek, Weitere Sci-Fi (redaktionell pflegbar).
- **Series**: Universum, Titel, Kürzel, Slug, Typ (Serie/Filmreihe), Laufzeit, Beschreibung, Logo/Bild, Sortierung, sichtbar.
- **Season**: Serie, Nummer, Beschreibung.
- **Episode**: Staffel, Nummer (in Staffel + gesamt), Titel DE, Originaltitel, Kurzinhalt, Inhalt, Kritik, Fazit, Note, Regie, Story, Drehbuch, Gaststars, Erstausstrahlung DE/US, Quoten DE/US (eigene Tabelle), Galerie, Autor(en). Filme werden als Episoden einer Filmreihe abgebildet.
- **Character**: Serie(n), Name, Schauspieler, Biografien, Daten, Bilder.
- **Article** (Magazin): Typ (News, Focus/Kolumne, Rezension, Special), Titel, Schlagzeile, Einleitung, Inhalt (Rich Text), Titelbild, Quelle (Name/URL), Serienbezug (n:m), Tags, Artikelserie, Autor(en), Aufrufe, Status, Veröffentlichungszeitpunkt.
- **Review-Daten** zu Rezensionen: Bezugsobjekt (Buch/Film/Spiel) mit typischen Feldern (ISBN, Verlag, Jahr, Entwickler …) und Teilwertungen.
- **ArchivePage**: Bereich (Technikcenter, Jahresrückblick, Rezept …), Titel, Inhalt, Anhänge.
- **Author**: Name, Bio, Bild, optional verknüpft mit einem User (Redaktionsmitglied), Flag „Autorenseite öffentlich“. *(Meine Entscheidung:)* Alte Redakteure werden mit dem Namen übernommen, unter dem sie schon auf der alten Seite öffentlich publiziert haben; ihre Autorenseite zeigt nur Name und Beitragsliste. Bio und Bild nur, wenn die Redaktion sie freischaltet. Ein Redakteur kann auf Wunsch auf „Ehemaliges Redaktionsmitglied“ anonymisiert werden.
- **Comment**: polymorph (Artikel, Episode, Medium); in Phase 1 nur Import von Text, Datum, Nickname und alter Benutzer-ID (keine E-Mail, keine IP). Felder für Phase 2 (User-Bezug, Moderation, Löschung auf Wunsch) vorgesehen.
- **Redirect**: alter Pfad + Query → neues Ziel, Statuscode, Trefferzähler.
- **LegacyId**-Mapping (Quelltabelle + alte ID → neues Modell), damit Phase 2 Kommentare und Forum sauber verknüpfen kann.

Alle Inhalte sind redaktionell anlegbar, keine Serie, Rubrik oder Kategorie ist im Code fest verdrahtet.

### 5.4 Redaktion (Filament)

- Rollen und Rechte: **Admin**, **Chefredaktion**, **Redakteur** (Rechtepaket z. B. filament-shield / spatie/permission).
- Workflow: *Entwurf → Zur Prüfung → Veröffentlicht* (+ *Geplant*, *Archiviert*). Redakteure dürfen eigene Inhalte bearbeiten und einreichen; Chefredaktion gibt frei.
- Geplante Veröffentlichung, Versionsverlauf/Änderungsprotokoll, Vorschau.
- Medienbibliothek mit automatischen Bildgrössen.
- Verwaltung von Serien, Staffeln, Episoden, Charakteren, Tags, Autoren, Weiterleitungen.
- Dashboard: eingereichte Beiträge, geplante Beiträge, neueste Änderungen.
- Login nur für Teammitglieder (Accounts werden vom Admin angelegt). Das Benutzermodell ist dasselbe, das in Phase 2 für Mitglieder genutzt wird.

### 5.5 Import

- Laravel-Artisan-Befehle (`stvc:import …`), **wiederholbar und idempotent** (über das LegacyId-Mapping), einzeln pro Inhaltstyp ausführbar.
- Quelle: die alten Dumps in einer separaten, lesenden Datenbankverbindung (`legacy`) plus das entpackte `public_html` für Medien und hardcodierte Seiten.
- Dekodierung: `latin1` → UTF-8, `urldecode`, HTML-Entities auflösen, altes HTML bereinigen (Tags auf eine erlaubte Menge reduzieren, Inline-Styles/Font-Tags entfernen, interne Links auf neue URLs umschreiben).
- Hardcodierte Seiten werden aus den PHP/HTML-Dateien extrahiert (Inhaltsbereich `#inhalt`), `.doc`-Jahresrückblicke werden konvertiert oder als Anhang übernommen.
- Medien: nur referenzierte Dateien übernehmen und Inhalten zuordnen; nicht zuordenbare protokollieren.
- Import-Bericht: Anzahl pro Typ, Fehler, verwaiste Datensätze, Texte mit verdächtigen Kodierungsresten.

### 5.6 URLs und Weiterleitungen

- Neue, sprechende URLs, z. B. `/serien/voyager/staffel-1/der-fuersorger-teil-1`, `/magazin/news/2015/tod-einer-legende-leonard-nimoy-verstorben`.
- Weiterleitungstabelle befüllt durch den Import für alle bekannten Altmuster: generierte Dateien (`/artikel/news/news_<ts>.php`, `/voyager/episodenguide/episode_<n>.php`, …), `.stvc`-Endungen, `ressorts.stvc?ressortnummer=`, `rubriken.stvc?rubriknummer=`, Archivseiten. Nicht zuordenbare Altpfade → passende Übersichtsseite statt 404.
- voyager-center.de und voyagercenter.de → 301 auf stvc.de mit gleicher Pfadlogik.
- Sitemap und strukturierte Daten (Article, TVEpisode).

### 5.6a Alte Community zwischen Phase 1 und 2 (entschieden: nur lesen)

- Beim Livegang von Phase 1 läuft die alte Seite **schreibgeschützt** auf einer Unteradresse weiter (z. B. `alt.stvc.de`): Login, Registrierung, Forum-Schreiben, Chat, Nachrichten und alle Formulare werden deaktiviert; Forum und Profile bleiben lesbar.
- Alte Community-URLs (Forum, Profile, Chat, Brücke …) leiten in Phase 1 **temporär (302)** auf die entsprechende Seite unter `alt.stvc.de`. Erst in Phase 2 werden sie per 301 auf die importierten Threads/Profile umgestellt.
- Da nichts mehr geschrieben wird, ist das vorhandene Backup die endgültige Datenquelle für den Phase-2-Import. Die schreibgeschützte Altseite wird nach Abschluss von Phase 2 abgeschaltet.
- Hinweisbanner auf der Altseite: „Archiv – das neue STVC findest du auf stvc.de“.
- Weil der alte Code unsicher ist, läuft die Altseite isoliert (eigener Container/VHost, eigene DB-Benutzer nur mit Leserechten).

### 5.7 Design

- Basis: Claude-Design-Entwurf (`DATEN/stvc-new-design/`), angepasst an die neue Struktur; Hell-/Dunkel-Modus bleibt.
- Seitentypen Phase 1: Startseite, Serienübersicht, Serie, Staffel/Episodenguide, Episode, Charakter, Magazin-Übersicht, Artikel, Archiv-Übersicht und -Seite, Suche, Autorenseite, Intern-Seiten, 404.
- Barrierefreiheit WCAG 2.1 AA als Ziel.

### 5.8 Datenschutz und Recht

- Impressum und Datenschutzerklärung neu (Verantwortlicher: neuer Betreiber).
- In Phase 1 werden keine personenbezogenen Mitgliederdaten öffentlich angezeigt. Importierte Kommentare bleiben bis zur Klärung in Phase 2 unsichtbar.
- Das Backup bleibt ausserhalb des Repositorys.

## 6. Dem Builder überlassen

- Paketwahl im Detail (Rechte-Paket, Rich-Text-Editor, HTML-Purifier), Projektstruktur, Teststrategie.
- Genaue Slug-Regeln und URL-Schema, solange sprechend und stabil.
- Wie die Weiterleitungen technisch ausgewertet werden (Middleware/Fallback-Route).
- Ob Promotion-Videos in alten Formaten (WMV, AVI, MPEG) konvertiert oder weggelassen werden.
- Deployment-Setup (Server wird organisiert), CI.
