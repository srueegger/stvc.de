# Phase 2b – Übergaben an die Folgepläne 2c und 2d

Stand nach Abschluss von Plan 2b (Forum, Branch `relaunch/phase2b`). Abnahme lokal in ddev mit der
echten alten Forendatenbank am 13. Dezember 2026. Diese Notiz enthält nur Zahlen und Abläufe, keine
Namen, Nicknames, Adressen, Thementitel oder Beitragsinhalte.

## Schnittstellen für 2c und 2d

- **`App\Forum\Events\ForumPostCreated`** (`public readonly ForumPost $post`) – ein Mitglied hat
  einen Beitrag geschrieben, auch den ersten Beitrag eines neuen Themas (`CreateThread`,
  `CreateReply`). Die Antwort-Mails (Task 10) hängen hier; 2c vergibt hier die Punkte.
- **`App\Forum\Events\ForumPostDeleted`** (`public readonly ForumPost $post`,
  `public readonly ?User $by`) – ein Beitrag wurde soft-gelöscht: vom Autor (`DeleteOwnPost`, `$by`
  = Autor), von der Moderation (`DeletePost`, `$by` = Moderator) oder mit dem ganzen Thema
  (`DeleteThread`, je Beitrag ein Event). 2c zieht hier die Punkte ab.
  Kein Event feuern: Ausblenden (`HidePost`), Zusammenfügen von Beiträgen (`MergePosts`, die
  aufgenommenen Beiträge werden soft-gelöscht), Zusammenfügen von Themen (`MergeThreads`, Beiträge wandern)
  und die Anonymisierung eigener Beiträge (`AnonymizeOwnPosts`, Abfrage ohne Model-Events). 2c muss
  entscheiden, ob dort Punkte wandern oder verfallen.
- **`ForumThread::effectivePointsPerPost(): int`** – Punkte pro Beitrag: Wert des Themas
  (`forum_threads.points_per_post`, nullable; aus den Altdaten bei 578 Themen gesetzt), sonst der
  des Forums (`forums.points_per_post`, Standard 50, im Backend pflegbar).
- **`App\Models\MemberWarning`** – Verwarnungen (`user_id`, `issued_by_id`, `issued_by_name`,
  `post_id`, `level` 1–5, `reason`, `is_active`, `issued_at`). Angelegt von der Moderation am
  Beitrag (`WarnMember`) und vom Import (`warnings`); im Backend am Mitglied sichtbar
  (`WarningsRelationManager`, nur lesend). 2c (Ränge, Sperren) baut darauf auf.
- **`forums.polls_allowed`** – Schalter pro Forum, importiert aus der Altspalte (1 Forum erlaubt
  Umfragen), im Backend pflegbar, im Frontend noch ohne Wirkung. **Nicht importiert** und Sache von
  2c: die Altumfragen (42 an Themen, Datenbank `stvcumfragen`) und die Themenbewertungen
  (`themen.bewertungen`).
- **Autorenfälle:** `author_id` null mit `author_name` (Altbeitrag eines gelöschten Mitglieds),
  `author_hidden` (anonymisiertes Konto) – `authorLabel()` und `authorProfileUrl()` aus
  `App\Models\Concerns\HasForumAuthor` (an Beiträgen und Themen) decken alle Fälle ab; Profile-Abschnitte in 2d sollten sie wiederverwenden.

## Abnahme mit echten Daten

### Altdaten laden

`ddev import-db --database=legacy_stvcforum --file=DATEN/legacy/mysql/stvcforum.sql` (der Dump
enthält keine `USE`-Anweisung, er landet unverändert in `legacy_stvcforum`). Tabellen: 383'061
Beiträge, 2'887 Themen. Vorher `migrate --force` (eine ausstehende additive Migration).

### Import (`stvc:import forum_structure forum_threads forum_posts forum_subscriptions warnings`)

Erster Lauf auf der Dev-Datenbank (Mitglieder aus 2a vorhanden, Forentabellen leer), mit
`--no-reindex`, Laufzeit **22 Sekunden**:

| Kennzahl | Anzahl |
|---|---|
| Kategorien | 9 |
| Foren | 45 (Forum 37 `moderators`, Foren 36 und 41 `admins`, sonst `all`) |
| Forenmoderatoren (Zuordnungen) | 57 |
| Themen angelegt | 2'886 (1 übersprungen: ohne Beiträge) |
| davon geschlossen / angepinnt | 1'016 / 1 |
| Themen ohne Konto des Autors | 434 (49 Nicknames ohne Konto) |
| Beiträge angelegt | 383'053 (8 verwaist übersprungen) |
| Beiträge ohne Konto des Autors | 37'591 (71 Nicknames ohne Konto, alle gelöschte Altmitglieder) |
| Beiträge nach 2019 | 1 (ein Testbeitrag der Altseite, importiert) |
| Beiträge mit leerem Text | 3 (schon in den Altdaten leer) |
| Abos angelegt | 1'406 von 2'187 Altzeilen (499 doppelt, 271 Nickname ohne Konto, 11 Thema unbekannt); 393 mit Mail |
| Mitglieder mit übernommenen Abos | 219 |
| Verwarnungen angelegt | 48 von 94 (46 Nickname ohne Konto) |

Zweiter Lauf: überall 0 angelegt, 0 aktualisiert; Laufzeit **3,5 Sekunden**.

Nach der Korrektur am Konverter (siehe unten, `VERSION` 1 → 2): dritter Lauf 383'053 Beiträge
aktualisiert (alle neu umgewandelt), sonst 0, Laufzeit 22 Sekunden; vierter Lauf wieder 0 / 0 in
4 Sekunden.

### Suche

`scout:sync-index-settings`, dann `scout:import "App\Models\ForumPost"`: 383'053 Dokumente im
Index `forum_posts`, **14–21 Sekunden** (Meilisearch lokal, synchron ohne Queue). Stichprobe über
`/forum/suche` mit einem häufigen Begriff: 20 Treffer auf der ersten Seite, erste Abfrage 0,3–0,4 s
(kalter Cache), danach rund 30 ms.

### Darstellung der Beiträge

Vergleich mit der Altdarstellung über eine Nachbildung der Altlogik (`formatieren()`,
`formatierungscodes()`, Smileys), verglichen wurde der sichtbare Text (Buchstaben und Ziffern):

| Stichprobe (zufällig, öffentliche Foren) | geprüft | gleich |
|---|---|---|
| 2005 | 20 | 20 |
| 2010 | 20 | 20 |
| 2018 | 20 | 20 |
| tief verschachtelte Zitate (≥ 4 Ebenen) | 10 | 9 (1 Abweichung nur im Vergleichsskript: `@` nach Zeilenumbruch als E-Mail gewertet) |
| Spoiler | 10 | 10 |
| Windows-1252-Bytes | 10 | 10 |
| Smileys | 10 | 10 |
| `beitragid`-Links | 10 | 10 |

Vor der Korrektur wich 1 weitere Stichprobe ab: ein Schliesscode `{.zt}` ohne offenes Zitat stand
als Text da. Die Altseite machte daraus ein `</cite>`, das der Browser verwarf. Betroffen waren
17 Beiträge (18 Stellen). Korrigiert (Ruling R13-1).

SQL-Prüfung aller 383'053 gespeicherten `body`: **0** mit `{f}`, `{zt}`, `&lt;fett&gt;`, `<script`
oder `style=`. Übrig gebliebene Codes als Text (alle auch in der Altdarstellung als Text sichtbar,
weil ohne Gegenstück oder ohne Anführungszeichen): `{.l}` 17 Beiträge, `{l …}` ohne Ende 13,
`{b …}` ohne Anführungszeichen 12, `<url>` ohne `name` 8 bzw. `</url>` 9, `{.z}` 5, `{.f}` 6,
`</bild>` 6, `{media}` mit Zeilenumbruch vor der Adresse 3–4, weitere einzelne Codes unter 5.

Zurückgestellte Konverter-Punkte aus dem Ledger, gegen die echten Daten gezählt:

- Relative `beitragid-N.stvc`-Links ohne `/community/forum/`: **0** in den Altdaten (alle 8'651
  Beiträge mit `beitragid` nutzen absolute oder `/community/forum/`-Adressen; 8'630 Beiträge
  verlinken jetzt auf `/forum/beitrag/N`, 201 auf `/forum/thema/N`).
- Numerische Windows-1252-Referenzen `&#128;`–`&#159;`: **0** in den Altdaten und im Ergebnis.
- Bild-URLs auf voyager-center.de: 0 Bilder mit absoluter Adresse; 2 Beiträge mit absolutem Link.
- Bilder ohne `https` werden als Link „Bild: …“ gezeigt: 18'958 Beiträge. 797 Beiträge verlinken
  noch alte `/community/…`-Adressen (Weiterleitungen aus Phase 1/2a bzw. Task 12).
- Zusammenfügen ausgeblendeter und sichtbarer Beiträge (Task 8): Der Import legt **0**
  ausgeblendete Beiträge an (die Altdaten kennen kein Ausblenden). Der Fall entsteht nur durch
  Moderation im neuen System und bleibt offen (siehe unten).

### Browser (Chromium headless im Web-Container gegen `https://stvc.ddev.site`)

Je hell und dunkel, 1280 px und 375 px: Übersicht, grösstes Forum (418 Themen), längstes Thema
(30'801 Beiträge, erste und letzte Seite 1'541), Permalink auf einen Beitrag in der Mitte (landet
auf Seite 771 mit Anker), Suche, Abos (Testmitglied), Testthema (Testmitglied und
Testmoderation), Meldeliste (Testmoderation). Alle 40 Aufrufe: Status 200, kein horizontales
Scrollen, keine Konsolen- oder JS-Fehler, erwartete Elemente vorhanden, Hintergrund folgt dem Modus.

Abläufe mit zwei erfundenen Testkonten (`@example.test`, Mitglied und globale Moderation):

1. Testmitglied eröffnet zwei Themen in einem kleinen öffentlichen Forum und antwortet (nach
   der 20-Sekunden-Sperre) in einem davon.
2. Testmoderation antwortet im zweiten Thema → genau 1 Mail „Neue Antwort in: …“ an die
   `@example.test`-Adresse des Testmitglieds (Mailpit, nach `queue:work --stop-when-empty`).
3. Testmitglied meldet den Beitrag der Moderation → Meldung erscheint in der Meldeliste.
4. Testmoderation: Thema A in Thema B **zusammengefügt** (A leitet auf B weiter, 4 Beiträge in B),
   B in ein anderes Forum **verschoben**, B **geschlossen**. 3 Einträge im Protokoll.
5. Abo-Seite des Testmitglieds zeigt das Thema.

Danach entfernt: 2 Themen, 4 Beiträge (auch aus Meilisearch), 2 Abos, 2 Lesemarken, 1 Meldung,
3 Protokolleinträge, Rollen und die beiden Testkonten; Zähler der zwei betroffenen Foren neu
gerechnet, Auto-Increment-Werte zurückgesetzt, Mailpit geleert, Cache geleert. Danach: 1'949
Konten, keine `@example.test`-Adresse, 383'053 Beiträge in Datenbank und Index.

Vor den Abläufen geprüft: `MAIL_MAILER=smtp` auf `127.0.0.1:1025`, dort lauscht Mailpit im
Web-Container.

### Antwortzeiten (lokal, `curl` im Web-Container, je 5 Aufrufe, ohne Ausreisser)

| Seite | Zeit |
|---|---|
| Übersicht `/forum` | 19–23 ms |
| grösstes Forum, Seite 1 | 20–22 ms |
| längstes Thema, Seite 1 (inkl. 301 auf die Slug-Adresse) | 39–47 ms |
| längstes Thema, Seite 771 bzw. letzte Seite 1'541 | 47–67 ms bzw. 54–57 ms |
| Permalink → Seite 771 | 59–64 ms |
| Suche | 30–36 ms (erste Abfrage 0,44 s) |
| `sitemap.xml` | 29–32 ms (erster Aufruf 0,19 s) |

### Alte Adressen (`curl -I`)

- 5 × `themaid-N.stvc` → 301 auf `/forum/thema/N-slug`; 5 × `themaid-N-seite-2.stvc` → 301 auf
  Seite 1 (alt 10, neu 20 Beiträge pro Seite); `themaid-N-seite-1541.stvc` des längsten Themas →
  `?page=771`.
- 5 × `beitragid-N.stvc` → 301 auf `/forum/beitrag/N` → 302 auf die Themenseite (200).
- 5 × `forumid-N.stvc` → 301 auf `/forum/{slug}`.
- Unbekanntes Thema, unbekannter Beitrag und die nicht öffentlichen Foren 36 und 37 → 302 auf
  `/forum` (verrät nichts).

## Hinweise für den Livegang (1d)

- **Suche:** nach dem Deploy `scout:sync-index-settings`, danach einmal
  `scout:import "App\Models\ForumPost"` (der Forenimport macht das ohne `--no-reindex` selbst).
- **Queue-Worker** nötig: Antwort-Mails an Abonnenten, mit `SCOUT_QUEUE=true` auch das Nachführen
  des Index nach Schreiben, Moderation und Anonymisierung. Ohne Worker bleiben Mails und
  Indexänderungen liegen. Die Mail wird beim Versand erneut geprüft (Ruling R10-1).
- **Import vor dem Livegang** in dieser Reihenfolge: `members awards`, dann die fünf Forentypen.
  Danach im Backend nichts an Altforen ändern, bevor der letzte Import gelaufen ist; geänderte
  Foren und Kategorien schützt `locally_modified_at`, Abos laufen je Mitglied nur einmal.
- **Browser-Tests:** Der frühere Flake in `ForumEditorTest` war ein echter Fehler (vor dem
  Livewire-Start getippte Eingaben gingen verloren) und ist site-weit behoben (Ruling RF-1,
  `resources/js/keep-typed-input.js`). Inline-Skripte brauchen bei einer späteren CSP eine Nonce.
- **Leistung:** Die grossen Seiten bleiben lokal unter 70 ms. Moderatoren laden eine
  Livewire-Komponente je Beitrag (eine Abfrage je Beitrag, 20 pro Seite); die Suche macht eine
  zweite Zählabfrage (`maxTotalHits` 1'000), die Suchroute ist nicht gedrosselt.

## Offene Punkte

- **2c – Punkte:** Listener auf `ForumPostCreated` und `ForumPostDeleted`; Umgang mit
  Ausblenden, Zusammenfügen und Anonymisieren (feuern kein Event) festlegen.
- **2c – Umfragen und Themenbewertungen** importieren und anzeigen (`polls_allowed` vorhanden).
- **Zusammenfügen ausgeblendeter und sichtbarer Beiträge** (Task 8) kann ausgeblendeten Inhalt
  sichtbar machen; Moderation darauf hinweisen oder die Aktion für gemischte Auswahl sperren.
- **Permalinks zusammengefügter (aufgenommener) Beiträge** antworten mit 404.
- **Abo-Import einmal je Mitglied:** Abos, die nach dem ersten Import im Altsystem angelegt
  werden, kommen nicht mehr (Planentscheid).
- **Abbestell-Link per GET** ändert sofort (Link-Scanner), kein `List-Unsubscribe`-Header.

Zurückgestellte Kleinigkeiten aus den Reviews (Auswahl, vor dem Livegang ansehen): Rate-Limits für
Antworten und Meldungen nicht atomar; `edited_at` auch ohne Änderung; 50'000-Zeichen-Grenze misst
HTML statt Text; im Backend gelöschte leere Altkategorie bzw. -forum entsteht beim Re-Import neu;
Slug-Änderung eines Forums ändert die öffentliche Adresse ohne Weiterleitung; offene Meldungen zu
später gelöschten Beiträgen bleiben offen; `viewed_threads` in der Session unbegrenzt; Sitemap als
eine Datei; anonymisierte Themen ohne `locally_modified_at` (Titel bei Re-Import überschreibbar).

## Entscheidungen während der Umsetzung (Rulings, korrigierbar)

- PF1 [T1/T2] Ruling: T1 legt `body` ohne Cast an; T2 fügt `ForumHtmlCast` hinzu — Plan sagt es so — Kosten: keine.
- PF2 [T4/T11] Ruling: T4 liefert `searchableModels()` = [] solange `ForumPost` nicht `Searchable` ist; T11 trägt `ForumPost` dort ein — sonst bricht der Import-Befehl beim Reindex — Kosten: keine.
- U1 [Auftraggeber] Ruling: neue Beiträge ohne Smiley-Codes, Emojis als Unicode; Smileys nur im Altformat.
- R3-1 [T3] Ruling: überkreuzte Verschachtelung → innere Elemente schliessen und wieder öffnen, kein sichtbarer Restcode — Kosten: minimal andere Darstellung als Alt-HTML.
- R3-1b [T3] Ruling: R3-1 gilt nur für Inline-Elemente (strong/em/u); innere Blöcke (blockquote/details) werden beim überkreuzten Schliessen geschlossen, nicht wieder geöffnet — Browser-Verhalten und Altdarstellung — Kosten: Rest eines Zitats nach überkreuztem Code erscheint ohne Zitatrahmen.
- R3-2 [T3] Ruling: `toHtml` ohne E-Mail-Zähler, der Import braucht keine Warnung pro Beitrag — Kosten: Bericht ohne Zahl entfernter Adressen.
- R4-1 [T4] Ruling: `forums.locally_modified_at` per additiver Migration nachgezogen (Plan-Lücke T1) — Kosten: keine.
- R4-2 [T4] Ruling: Konverter-Version im Beitrags-Hash, damit Verbesserungen bei Re-Import greifen — Kosten: einmaliger Voll-Re-Import nach Versionswechsel (lokal 22 Sekunden).
- R4-3 [T4] Ruling: lokal geänderte Foren behalten auch `category_id`, `polls_allowed`, `points_per_post` — Kosten: keine.
- R4-4 [T4] Ruling: Zuordnungsliste wird erst im Import geladen, Config wirft nie — Kosten: keine.
- R4-5 [T4] Ruling: additive Spalte `forum_categories.locally_modified_at`; Import überspringt Name, Beschreibung und Position, wenn gesetzt — Plan-Lücke analog R4-1 — Kosten: keine.
- R7-1 [T7] Ruling: Livewire `payload.max_nesting_depth` 10 → 100 (app-weit) — tiefe Altzitate sonst nicht editierbar, Filament begrenzt bei 100 — Kosten: grösserer erlaubter Payload-Pfad.
- R7-2 [T7] Ruling: Löschen des letzten, einzigen Beitrags soft-löscht das Thema mit — sonst leeres Thema — Kosten: keine.
- R8-1 [T8] Ruling: Schliessen, Anpinnen und Umbenennen ohne Neuberechnung der Zähler (keine Zahl ändert sich) — Kosten: keine.
- R8-2 [T8] Ruling: reine Beitragsaktionen (ausblenden, löschen, zusammenfügen, bearbeiten) markieren nur die Beiträge, nicht das Thema — Import rechnet Zähler ohnehin neu — Kosten: keine.
- R10-1 [T10] Ruling: Nachprüfung beim Versand aus der Queue (Beitrag inzwischen ausgeblendet oder gelöscht, Forum gesperrt, Konto anonymisiert, abbestellt) — Anti-Ziel private Inhalte an Dritte — Kosten: eine Prüfung mehr pro Mail.
- RF-1 [Flake-Fix] Ruling: Erhalt vor dem Livewire-Start getippter Eingaben site-weit im JS-Bundle für alle `wire:model`-Felder — betrifft auch Login und Registrierung — Kosten: ein kleines Skript im Bundle.
- R12-1 [T12] Ruling: Forum-Seitenzahl alter Adressen ebenfalls auf die letzte Seite deckeln (sonst 301 auf 404) — Kosten: keine.
- R13-1 [T13] Ruling: Ein `{.zt}` ohne offenes Zitat wird verworfen statt als Text gezeigt (Altseite: verwaistes `</cite>`, vom Browser ignoriert); `</zitat>` ohne Gegenstück bleibt Text wie in der Altdarstellung. Weicht vom Plan ab („`a{.zt}` → Text“) — echte Daten: 17 Beiträge zeigten sonst einen Code — Kosten: `LegacyPostConverter::VERSION` 2, einmaliger Re-Import.
- RF-3 [Abschluss] Ruling: Alt-Forenmoderatoren werden unbestätigt importiert (`forum_moderator.confirmed_at` = null) und wirken erst nach Bestätigung durch einen Admin (Mitglieder-Backend, „Vorgemerkte Rollen bestätigen“, nur für zurückgeholte Konten). Der Spec verlangt das; Plan Task 4 wich ab — Kosten: Altmoderatoren brauchen eine Bestätigung. Stand Dev-DB: alle 57 Alt-Zuordnungen vorgemerkt.
- RF-4 [Abschluss] Ruling: Alte `themaid-N-seite-M` eines zusammengeführten Themas führen auf Seite 1 des Ziels, wie die Themenseite selbst — bei verschränkten Beiträgen gibt es keine exakte alte Seite — Kosten: Besucher landen am Anfang statt an der alten Stelle.
- RF-5 [Abschluss] Ruling: Das Forum-Formular im Backend zeigt und speichert nur bestätigte Moderatoren; wer dort ausgewählt wird, ist bestätigt. Vorgemerkte bleiben vorgemerkt, wenn das Forum aus anderem Grund gespeichert wird — Kosten: keine.

## Abschluss-Review und Fix-Welle

Die Gesamtprüfung des Branches fand drei wichtige Punkte, alle behoben (Tests rot→grün, danach Nachprüfung ohne Befund):

- Zusammenfügen von ausgeblendeten und sichtbaren Beiträgen wird abgelehnt (sonst wurde Ausgeblendetes öffentlich).
- Moderation an bereits gelöschten Beiträgen/Themen ist gesperrt; Löschen läuft bedingt in der Transaktion, `ForumPostDeleted` feuert genau einmal pro tatsächlich gelöschtem Beitrag (wichtig für die Punkte in 2c).
- Alt-Forenmoderatoren erst nach Admin-Bestätigung wirksam (RF-3).

Dazu: Zitieren nur aus dem eigenen Thema, `ForumCounters::forum()` ohne Sortierung aller Beiträge (grösstes Forum vorher bis 0,84 s pro Antwort), Thema löschen ohne alle Beiträge zu laden, feste Links zusammengefügter Beiträge führen zum verbleibenden Beitrag (`merged_into_post_id`), Suchindex-Abgleich nach Protokoll und Events, Anonymisieren friert Altbeiträge nicht mehr ein, erfundene Namen in den Test-Fixtures.

Stand: Unit/Feature 1'367, Browser 114, alle grün.

## Zurückgestellte Kleinigkeiten (aus den Reviews)

Vor dem Livegang ansehen:

- Moderation: Ein beim Zusammenführen älterer, ausgeblendeter Beitrag der Quelle kann erster Beitrag des Zielthemas werden; Thema nur mit ausgeblendeten Beiträgen bleibt indexierbar. Zusammenfügen von Beiträgen sperrt die Zeilen nicht (Wettlauf mit gleichzeitigem Löschen).
- Abos: Abbestellen per GET-Link (Link-Scanner können Mails abschalten), kein `List-Unsubscribe`-Header. Abo-Import läuft je Mitglied nur einmal.
- Suche: Route ohne Drosselung; pro Suche eine zweite Zählabfrage (bis 1'000 IDs, `maxTotalHits`). Import-Reindex schreibt nur (veraltete Einträge fängt die Datenbankprüfung ab).
- Import: Im Backend gelöschte leere Altkategorie/-forum kommt beim nächsten Import wieder; Slug-Änderung eines Forums ohne Weiterleitung der neuen URL.
- Rate-Limits für Antworten und Meldungen prüfen und zählen nicht atomar.
- Verwarnungs-Import: `issued_at` fällt bei `zeit` = 0 auf „jetzt“ (in den echten Daten nicht vorgekommen).
- Formular-Fix: Erfassung bleibt nach dem Start aktiv (hält Element-Referenzen); Inline-Skripte brauchen bei einer späteren CSP eine Nonce.
- Sitemap: Änderungen erscheinen erst nach `stvc.cache.ttl` (600 s).

Kosmetik und Wartung (ohne Wirkung auf die echten Daten):

- Altformat: numerische cp1252-Referenzen, relative `beitragid`-Links, absolute Bild-URLs auf voyager-center.de (alle 0 in den echten Daten); Fehler von `preg_match_all` nicht geprüft; überkreuzte Codes können lange Ausgabe erzeugen.
- Import-Bericht: lokal geändertes Forum als „unchanged“ gezählt; Häufigkeiten nicht zugeordneter Nicknames ohne übersprungene Beiträge; Themen-Hash ohne Version der Textdekodierung; Testlücken (`beitraege_nach_2019`, fehlendes Forum/Kategorie); Abo an gelöschtem Zielthema möglich.
- Backend: Mehrfach-Löschen stapelt Meldungen; Löschen einer leeren Kategorie protokolliert mitgelöschte Foren nicht; Kategoriewechsel behält die Position; `ACCESS_LABELS` doppelt zum Enum; Umsortieren ohne Änderung wird protokolliert; Kategoriefilter beim Umsortieren nur in der Oberfläche.
- Lesen: Filter für ausgeblendete Beiträge doppelt in zwei Controllern; untypisierte Closure; Liste gesehener Themen in der Sitzung unbegrenzt; Browser-Fixture umgeht den Filter.
- Schreiben: `edited_at` auch ohne Änderung; 50'000-Zeichen-Grenze misst HTML; Kommentar zu `max_nesting_depth` ungenau (100 Segmente ≈ 49 Ebenen); ein Test prüft `ForumPostDeleted` beim Löschen des einzigen Beitrags nicht.
- Moderation: unbekannte Fehlerschlüssel in `ThreadModeration::finish()` unsichtbar; `ModerationLog` fast doppelt zu `ForumStructure::log`; `.fi-select-input`-Stil nicht eingegrenzt; eine Livewire-Komponente pro Beitrag für Moderatoren; Testlücken.
- Meldungen: Zähler „Moderation“ erst nach Neuladen aktuell; `ReportQueue::$status` nicht gesperrt; Beitrags-URL im Backend fest verdrahtet; offene Meldungen zu später gelöschten Beiträgen bleiben „offen“.
- Abos: „Alle als gelesen“ führt immer auf `/forum`; ein Test feuert das Event von Hand; `save()`/`saveQuietly()` uneinheitlich.
- Suche: Filtersyntax-Test mit trivialer zweiter Erwartung; gemischte Kommentarsprache im Test-Suchtreiber; Themen-Import reindexiert alle Beiträge; Sitemap in einer Datei (≈2'900 Themen, Grenze 50'000).
- Anonymisieren: Docblock eines Testhelfers falsch, Fall „anonymisierter Beitrag als letzter Beitrag eines fremden Themas“ ungetestet; anonymisierte Themen ohne `locally_modified_at`.
- Tests aus 2a verwenden noch „Captain Test“ als Fixture-Name.
