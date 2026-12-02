# Import-Probelauf mit den echten Altdaten (Phase 1b, Task 12)

Stand: 02.12.2026, Branch `relaunch/phase1b`. Lokal in ddev gegen die Alt-DB `legacy_stvcwebsite` und das entpackte `public_html` aus dem Backup. Diese Notiz enthält keine personenbezogenen Daten.

## Ablauf

```sh
# .env (nicht committet): LEGACY_DB_DATABASE=legacy_stvcwebsite,
# STVC_LEGACY_PUBLIC_HTML=/var/www/html/DATEN/legacy/homedir/public_html
ddev artisan migrate:fresh
ddev artisan db:seed --class=RoleSeeder
ddev artisan db:seed --class=StructureSeeder      # bewusst ohne DemoSeeder (Ruling AD)
ddev artisan stvc:import --report=storage/logs/import-probelauf.json
ddev artisan stvc:import --report=storage/logs/import-probelauf-2.json   # zweiter Lauf
# Schlussrunde (02.12.2026): storage/app/public vorher geleert, beide Läufe mit --no-reindex
```

`migrate:fresh --seed` aus dem Plan wurde bewusst nicht verwendet: mit `APP_ENV=local` läuft dort der `DemoSeeder`, dessen Demo-Serien echte Serien doppeln (`farscape-2`). Das steht jetzt im README.

| Lauf | Dauer (inkl. Suchindex) | Exit-Code | Fehler |
|---|---|---|---|
| 1 (leere DB) | 23 s (Schlussrunde ohne Suchindex: 27 s) | 0 | 0 |
| 2 (Wiederholung) | 10 s (Schlussrunde: 10 s) | 0 | 0 |

Der Probelauf wurde nach den Korrekturen unten vollständig auf frischer DB wiederholt. Alle Zahlen hier stammen aus diesem letzten Durchgang.

## Zähler Lauf 1

| Typ | angelegt | aktualisiert | übersprungen | Warnungen |
|---|---|---|---|---|
| authors | 78 | 0 | 0 | 0 |
| series | 7 | 0 | 0 | 0 |
| episodes | 806 | 0 | 0 | 7 |
| viewerships | 1'170 | 0 | 88 | 464 |
| characters | 17 | 0 | 0 | 0 |
| articles | 2'870 | 0 | 0 | 64 |
| reviews | 77 | 0 | 0 | 0 |
| archive | 41 | 0 | 0 | 0 |
| files | 86 | 1 | 27 | 89 |
| media | 8'731 | 0 | 895 | 87 |
| comments | 2'778 | 0 | 41 | 5 |
| redirects | 16'751 | 0 | 30 | 8 |
| redirect_links | 0 | 489 | 0 | 0 |

Kennzahl: 1'339 interne Links in 489 Datensätzen umgeschrieben.

Zu `media`: 8'731 angelegt = 8'291 Media plus 440 kopierte Inhaltsbilder. In einer früheren Fassung dieser Notiz standen 8'290 angelegt und 441 „aktualisiert“. Das war ein Artefakt des lokalen Probelaufs: `storage/app/public` war von früheren Läufen nicht geleert, die Inhaltsbilder lagen schon auf der Disk und zählten deshalb als „aktualisiert“. Für den letzten Durchgang (Schlussrunde, unten) wurde die Disk vorher geleert.

## Soll-Mengen (Spec §3) gegen Ergebnis

| Quelle | Soll | Ergebnis | Bemerkung |
|---|---|---|---|
| `episoden` | 806 | 806 Episoden | vollständig |
| `struktur_3` Episodenguide | 795 | 795 zugeordnet, 647 mit Inhalt/Kritik | 148 Altzeilen haben nur Metadaten (Regie, Drehbuch, …), keinen Text. Das deckt sich mit der Alt-DB. |
| Quoten `struktur_8`/`struktur_9` | 797 / 461 (ca. 1'250) | 740 / 430 = 1'170 | 88 übersprungen: 68 ohne passende Episode, 20 inaktiv. Summe 1'258 = Soll. |
| `struktur_17` News | 2'729 | 2'729 | 2'661 News veröffentlicht, 6 Entwürfe (ohne Erstellungsdatum). Unterteilungen „Kolumne“ und „Special“ werden zu Focus und Special (Plan). |
| `struktur_5`/`6`, `artikelserien` | 89 / 55 / 18 | 68 Focus + 21 Technikcenter-Seiten / 55 / 18 | 126 Focus-Artikel insgesamt (inkl. Unterteilung Kolumne) |
| Rezensionen `struktur_2`/`4`/`13` | 33 / 32 / 12 | 77 | vollständig |
| `struktur_11` Kochrezepte | 20 | 20 | |
| `redakteure` | 78 | 78 Autoren | |
| `struktur_7` Charaktere | 17 | 17 | |
| `artikelkommentare` | 2'819 | 2'778 | 40 ohne Text, 1 ohne Ziel |
| `mediakommentare` | 874 | 0 Kommentare | Ruling AA: Das sind Bildunterschriften. Sie stecken als Bildtexte in den Medien. |
| `newsspecials` | 3 | 0 | laut Plan nicht übernommen (es sind Rubrikbezeichnungen, keine Inhalte) |
| Hardcodierte Seiten | ca. 30–60 + .doc | 86 Dateiseiten + 1 Anhang | Archiv: 127 Seiten (Technikcenter 25, Jahresrückblicke 35, Kochrezepte 20, Newsletter 47) |
| Medien | – | 8'291 Media + 440 Inhaltsbilder | Cover 2'948, Galerien 5'342, 1 Anhang |
| Weiterleitungen | – | 16'751 (alle 301) | 30 alte Datensätze ohne importiertes Ziel |

## Warnungen nach Ursache (Top 10, Lauf 1)

724 Warnungen insgesamt, 0 Fehler (Schlussrunde mit E-Mail-Bereinigung in allen Importern; vorher 680). Die Konsole zeigt die Gruppen jetzt direkt. Der Bericht enthält weiter jede Warnung einzeln und zusätzlich `warning_summary`.

| # | Typ | Anzahl | Ursache | Bewertung |
|---|---|---|---|---|
| 1 | viewerships | 401 | Marktanteil ausserhalb 0–100 abgeschnitten (ohne Wert) | Altdaten (Prozentwert falsch erfasst), gewollt |
| 2 | viewerships | 56 | dasselbe für beide Marktanteile einer Zeile | wie 1 |
| 3 | media | 51 | Video-Platzhalter entfernt | Ruling Y, gewollt |
| 4 | files | 43 | E-Mail-Adressen/mailto aus Dateiseiten entfernt | Ruling R, gewollt |
| 5 | files | 33 | Inhaltsbild einer Dateiseite (Hinweis für Medienimport) | Ruling W, Bilder werden kopiert |
| 6 | media | 30 | nur Vorschaubild vorhanden | Original fehlt im Backup |
| 7 | articles | 27 | Quellen-URL ohne http(s) | nicht übernommen, gewollt |
| – | articles / episodes / comments | 37 / 7 / 4 | E-Mail-Adressen/mailto aus Texten entfernt (je Datensatz eine Warnung mit Anzahl) | Ruling AF, gewollt |
| 8 | redirects | 8 | alte Dateien ohne Weiterleitungsziel (je Ordner) | Downloads und Promos ohne Episode (130 Dateien) |
| 9 | files | 6 | kein Datum bekannt, Ersatzdatum | Ruling V |
| 10 | files | 4 | Dateityp nicht unterstützt (.HTM/.txt/.pp4) | Ruling X |

Übrige (je ≤ 4): E-Mail aus Kommentaren entfernt (4), ungültiges Ausstrahlungsdatum (3), Bilddateien ohne Datensatz (3 Ordner), weitere abgeschnittene Quotenwerte (4), Dateien ohne Inhalt (2), nicht kopierbare Bilddateien (2), fehlende Bilddatei (1), Kommentar ohne Ziel (1), Jahresseite fehlt (1).

## E-Mail-Bereinigung (Schlussrunde, Ruling AF)

`LegacyText::stripEmails()` entfernt Adressen (auch mit kodiertem `@`: `&#64;`, `&#x40;`, `%40`, `&commat;`) und löst mailto-Links auf (Linktext bleibt, ausser er ist selbst eine Adresse). `LegacyText::plain()`/`html()` wenden es auf alle importierten Texte an, `LegacyHtmlPage` nutzt denselben Helfer. Jeder Importer warnt pro Datensatz mit der Anzahl.

| Typ | Datensätze mit Warnung | entfernte Adressen/Links |
|---|---|---|
| articles | 37 | 51 |
| episodes | 7 | 7 |
| comments | 4 | 5 |
| files (Dateiseiten) | 43 | 184 |

Prüfung nach dem Lauf über alle Text-/JSON-Spalten von Artikeln, Episoden, Charakteren, Archivseiten, Kommentaren, Serien, Staffeln, Artikelserien, Autoren, Tags und Media: **0 Treffer** für das Adressmuster (roh und nach Entity-Dekodierung), **0 Treffer** für `mailto:`, `&#x40;` und `%40`. Übrig bleiben 17 Felder mit einem `@`, das keine Adresse ist (8 Kommentare mit Antworten wie „@Name“, 7 Artikel/1 Archivseite mit Social-Media-Handles oder Namen wie „X@Y“ ohne Domain, 1 Quellenname); im Rich Text speichert der Sanitizer es als `&#64;`.

## Prüfung auf Kodierungsreste

Geprüft wurden alle importierten Textfelder (Episoden, Artikel, Charaktere, Archivseiten, Kommentare, Serien, Autoren, Artikelserien, Tags, Bildtexte), 40'020 Werte. Prüfregel: `LegacyText::hasResidue`. Bei Rich Text wird der sichtbare Text geprüft (Tags entfernt, HTML-Escaping einmal aufgelöst, URLs im Text ausgenommen).

- Erster Lauf: **194 Treffer**. 148 News-Titel und 39 Bildtexte mit `&quot;` (doppelt kodiert), 6 Episodentexte mit `&UUML;`/`&AUML;` (Grossbuchstaben-Entities, teils doppelt kodiert), 1 Titel mit `&#345;`.
- Nach den Korrekturen: **0 Treffer**.
- Zusätzlich geprüft: Formatierungscodes des alten Redaktionssystems im Rich Text. Vorher 471 Artikel, 12 Episoden und 10 Archivseiten. Nachher 0.

## Stichproben gegen die Live-Seite

Vergleich mit www.voyager-center.de, eine Anfrage pro Seite. Die alte URL stammt aus der Weiterleitungstabelle. Verglichen wurde der Titel und je drei Textausschnitte (Anfang, Mitte, Ende), nach Normalisierung von Leerraum und Entities.

| # | Art | Alte URL | Titel | Text |
|---|---|---|---|---|
| 1 | News | /artikel/news/news_1081370417.php | ok | 3/3 |
| 2 | News | /artikel/news/news_1077892259.php | ok | 3/3 |
| 3 | News | /artikel/news/news_1171718897.php | ok | 3/3 (vorher 2/3, Befund B3) |
| 4 | News | /artikel/news/news_1078935149.php | ok | 2/3: Die Altseite zeigt eine als Text geschriebene URL mit `.stvc`, die DB hat `.php`. Der Inhalt ist gleich. |
| 5 | News | /artikel/news/news_1036609836.php | ok | 3/3 |
| 6 | Rezension Film | /artikel/filmrezensionen/filmrezension_7.php | ok | 3/3 |
| 7 | Rezension Spiel | /dossiers/startrekspiele/startrekspiel_7.php | ok (vorher nur „Review“, Befund B4) | 3/3 |
| 8 | Rezension Spiel | /dossiers/startrekspiele/startrekspiel_1.php | ok (vorher nur „Preview“, Befund B4) | 3/3 |
| 9 | Rezension Film | /artikel/filmrezensionen/filmrezension_5.php | ok | 3/3 |
| 10 | Rezension Film | /artikel/filmrezensionen/filmrezension_22.php | ok | 3/3 |
| 11 | Archiv Newsletter | /dossiers/newsletterarchiv/ausgabe6.html | zusammengesetzt¹ (vorher mit Seitenname in Grossbuchstaben, Befund B5) | 3/3 |
| 12 | Archiv Jahresrückblick | /dossiers/jahresrueckblicke/trek2002/phantastik2002.php | zusammengesetzt¹ | 3/3 |
| 13 | Archiv Technikcenter | /dossiers/technikcenter/technik_94.php | ok | 3/3 |
| 14 | Archiv Jahresrückblick | /dossiers/jahresrueckblicke/trek2000/trekgames2000.php | zusammengesetzt¹ | 3/3 |
| 15 | Archiv Newsletter | /dossiers/newsletterarchiv/ausgabe31.html | zusammengesetzt¹ | 3/3 |
| 16 | Episode VOY | /voyager/episodenguide/episode_114.php | ok | 3/3 |
| 17 | Episode VOY | /voyager/episodenguide/episode_28.php | ok | 3/3 |
| 18 | Episode ENT | /enterprise/episodenguide/episode_18.php | ok | 3/3 |
| 19 | Episode VOY | /voyager/episodenguide/episode_69.php | ok | 3/3 |
| 20 | Episode VOY | /voyager/episodenguide/episode_47.php | ok | 3/3 |

¹ Dateiseiten ohne eigene Überschrift heissen „Ordnertitel – Seitentitel“ (Task 8), damit die Seiten eines Ordners unterscheidbar sind. Auf der Altseite steht nur der Ordnertitel.

## Zweiter Lauf

- Alle Zähler `created = 0`, 0 Fehler.
- Media: 8'291 vor und nach dem Lauf, also keine neuen Media. Inhaltsbilder werden nicht neu kopiert (441 „aktualisiert“ = erneut eingebettet).
- Weiterleitungen: 16'751 vor und nach dem Lauf, 0 angelegt, 0 geändert. Die Menge (from/to/status) ist identisch (Prüfsumme).
- Inhalte: Die Prüfsummen über Titel und Bodys aller Artikel, die Episodentexte und die Archivseiten sind nach dem zweiten Lauf identisch.
- Bekanntes Rauschen: Der zweite Volllauf meldet trotzdem „aktualisiert“ (Artikel 544, Rezensionen 41, Archiv 9, Dateiseiten 13, Episoden 4, Media 441, redirect_links 489). Der Grund: Die Importer setzen Bodys auf den Altstand zurück, danach betten Medien- und Weiterleitungsimport Bilder und Links wieder ein. Der Endstand ist gleich, nur `updated_at` ändert sich. Das ist eine Folge der Migrationssemantik (Ruling N, README).

## Befunde und Korrekturen

Jeder Befund hat einen Regressionstest mit dem nachgestellten Altwert.

| # | Befund | Korrektur | Test |
|---|---|---|---|
| B1 | Grossbuchstaben-Entities `&UUML;`, `&AUML;`, auch doppelt kodiert (`&amp;UUML;`) in 6 Episodentexten | `LegacyText` löst sie zur gleichnamigen Entity auf (`&Uuml;` → Ü) | `LegacyTextTest`: upper-case umlaut entities |
| B2 | 148 News-Titel und 39 Bildtexte doppelt kodiert (`%26amp%3Bquot%3B`) | `LegacyText::plain` dekodiert verbliebene Entities ein zweites Mal (Klartext ist nie HTML) | `LegacyTextTest`: double-encoded entities |
| B3 | Formatierungscodes des alten Redaktionssystems standen als Text im Body (`{l ziel=…}…{.l}`, `{f}`, `{k}`, `{zt}`, `{b quelle=…}`, Tabellen-Codes `{t}/{sp}/{ze}`, ältere Schreibweise `{f Text f}`) | `LegacyText::html` übersetzt sie wie die alten Funktionen `vorbereiten()`/`formatierungscodes()`. Farbe, Schriftgrösse und Unterstreichung behalten nur ihren Text. E-Mail-Codes behalten nur den Linktext (keine Adressen). `{m}`/`{media}` bleiben für den Medienimport. | `LegacyTextTest`: 3 Tests |
| B4 | 12 Spielrezensionen hiessen nur „Review“/„Preview“ | Titel „Review („Spiel“)“ wie auf der Altseite. Der Rezensionsgegenstand heisst wie das Spiel. | `ReviewAndArchiveImportTest`: names game reviews after their game |
| B5 | 20 Newsletter-Seiten begannen mit „STAR TREK VOYAGER - CENTER“ | Seitenname auch in dieser Schreibweise entfernt | `FileArchiveImportTest`: strips the upper-case site name |
| B6 | Das erneute Einbetten schon kopierter Inhaltsbilder zählte als „angelegt“ (441 im zweiten Lauf) | zählt als „aktualisiert“. Angelegt heisst nur noch: Datei neu kopiert. | `MediaImportTest`: re-embedding counts as updated |

Aus dem Review von Task 11 übernommen:

| # | Punkt | Korrektur | Test |
|---|---|---|---|
| F1 | Links mit `sitzungsid` (6) blieben unaufgelöst | `LegacyLinkRewriter` ignoriert den Parameter | `RedirectImportTest`: ignores the sitzungsid parameter |
| F2 | Kurz-URLs aus der alten `.htaccess` fehlten | `path_redirects`: `quoten.php/.stvc` → Rubrik 46 (VOY), `enterprise/quoten.php/.stvc` → 48 (ENT), `promos.php/.stvc` → 23 (VOY), `/tng/` → Ressort 8 (Serienübersicht). Rubrik 50 (tng/sounds) → TNG. | `RedirectImportTest`: htaccess aliases and rubric 50 |
| F3 | Eine fehlende Relation (`TypeError` in `ContentUrl`) brach den ganzen Lauf ab | `RedirectImporter::redirectModel` fängt auch `TypeError` und meldet eine Warnung | `RedirectImportTest`: warns instead of aborting |
| F4 | Die Linkzahl stand als 1'145 Skip-Einträge im Bericht | eigene Kennzahl `metrics.redirect_links.links_rewritten`, auf der Konsole als Infozeile | `RedirectImportTest`: rewritten link count as a metric |
| F5 | Gleichartige Warnungen (ca. 460 Quotenwerte) verdeckten den Rest | Konsole zeigt die 10 häufigsten Warnungsgruppen (Zahlen → `#`, Details nach dem ersten Doppelpunkt gekürzt). Der Bericht behält alle Einzelwarnungen und hat zusätzlich `warning_summary`. | `ImportCommandTest`: groups repetitive warnings |

## Offene Punkte

1. Rauschen beim Volllauf (siehe oben). Die Bodys werden zurückgesetzt und wieder eingebettet. Nach dem Start der Redaktion darf der Import nicht mehr vollständig laufen (README). Falls gezielte Läufe häufig werden: Body-Vergleich gegen den nachbearbeiteten Stand.
2. 130 alte Dateien haben kein Weiterleitungsziel (Downloads, Promos ohne Episode, gelöschte News). Sie landen im Frontend auf 404.
3. Weiterleitungen zeigen teils auf unveröffentlichte Datensätze (Entwürfe). Das Frontend (1c) entscheidet zwischen 404 und Übersicht.
4. Externe Bilder aus `{b quelle=…}` (meist imageshack, heute tot) entfernt der Sanitizer, weil nur eigene Medien-Hosts erlaubt sind.
5. Tabellen-Codes (`{t}/{sp}/{ze}`, Warp-Tabelle u. ä.) werden zu Zeilen mit „ | “-Trennung. Echte Tabellen sind im Rich Text nicht erlaubt.
6. Die Einleitungstexte der Jahresrückblick-Indexseiten 2000/2001 fehlen (bekannt aus Task 8, Ruling U).
7. 3 Links mit `sitzungsid` in einer News bleiben unverändert. Sie zeigen auf News, die es in der Alt-DB nicht mehr gibt (kein Ziel).
8. Aus Task 10: explizite Spaltenliste beim Lesen der Kommentare und Moderationsstatus nur beim Anlegen sind in der Schlussrunde erledigt. Rubrik-20-Fallback unverändert.
9. Gezielte Läufe von Body-Typen (`episodes`, `articles`, `reviews`, `archive`, `files`) ziehen jetzt automatisch `media` und `redirects` nach (Ruling AE, README).
