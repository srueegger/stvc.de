# Phase 2c – Übergaben an Plan 2d

Stand nach Abschluss von Plan 2c (Punkte, Ränge, Freundschaften, Bewertungen, Umfragen; Branch
`relaunch/phase2c`). Abnahme lokal in ddev mit den echten Altdaten am 14. Dezember 2026. Diese Notiz
enthält nur Zahlen, Alt-IDs und Abläufe, keine Namen, Nicknames, Meinungen, Umfragetitel oder Kommentare.

## Schnittstellen für 2d

- **`App\Points\Points`** – einzige Buchungsstelle: `award()`, `reverse()`, `adjust()`. Buchungen liegen in
  `point_transactions` (Grund `PointReason`, Betrag, Basisbetrag, Happy Hour, zählt fürs Tageslimit).
  - 2d bucht beim Kommentieren eines Artikels `Points::award($user, PointReason::ArticleComment, 30, $comment)`
    (Wert `config('stvc.points.article_comment')`) und beim Löschen des Kommentars `Points::reverse(...)` für
    genau diese Buchung. Happy Hour, Tageslimit (3'000) und Statistik (Woche/Monat/Jahr) handhabt `award()`.
  - Das Löschen eines Forumbeitrags zieht ab, was gebucht wurde (E2); die Listener auf `ForumPostCreated` und
    `ForumPostDeleted` liegen unter `app/Points/Listeners`.
- **`App\Points\MemberStanding::refresh($user)`** rechnet Charakterpunkte und Rang eines zurückgeholten Kontos neu
  (nicht zurückgeholte Altkonten bleiben eingefroren, E6). Nach jeder Buchung läuft der Hook automatisch.
- **`App\Members\Listeners\RemoveCommunityTies`** hängt an `MemberAnonymized` bzw. an der Kontolöschung und räumt
  Freundschaften, Bewertungen und eigene Umfragekommentare auf. Umfragestimmen bleiben als anonyme Stimmen
  (Zähler unverändert), Punktebuchungen und Statistik bleiben für die Auswertung erhalten. Alles, was 2d
  an Mitgliedern hängt (Kommentare, Profilabschnitte), gehört in diesen Listener oder daneben.
- **`Poll`, `PollBox`, `CastVote`, `PollRules`** (Umfragen an Themen und Community-Umfragen) sind wiederverwendbar;
  `Poll` nutzt `HasForumAuthor` (`authorLabel()`, `authorProfileUrl()`).
- **`ProfilePresenter`** liefert Rang, Charakterpunkte, Freunde und Bewertung für das Profil; Abschnitte, die 2d im
  Profil ergänzt, hängen dort an. Öffentlich im Profil: Rang, Charakterpunkte, Punkte, bestätigte Freunde, Bewertung
  mit Meinungen, aktuelle Umfrage. Nur für das Mitglied selbst: Anfragen, Buchungsliste, Aktivitätsquote im Detail.
- **Routen:** `/mitglieder/rangliste`, `/konto/punkte`, `/konto/freunde`, `/mitglieder/{nickname}/freunde`,
  `/mitglieder/{nickname}/umfragen`, `/umfragen`, `/umfragen/{id}`, `/umfragen/neu`. `umfragen` und `rangliste`
  stehen in `Page::RESERVED_SLUGS` und `RedirectResolver::SITE_PREFIXES`; der Nickname `rangliste` ist bei
  Registrierung und Umbenennung gesperrt.
- **Scheduler:** `stvc:points-daily` täglich 00:05 (siehe README).

## Abnahme mit echten Daten

### Altdaten laden

`ddev import-db --database=legacy_stvcumfragen --file=DATEN/legacy/mysql/stvcumfragen.sql` (der Dump enthält keine
`USE`-Anweisung). `legacy_stvc` und `legacy_stvcforum` waren aus 2a/2b vorhanden. `migrate --force`: nichts offen
(die Migrationen von 2c liefen schon während der Entwicklung).

### Import (`stvc:import friendships ratings point_statistics polls --no-reindex`)

Erster Lauf, Laufzeit rund **13 Sekunden**, 0 Fehler:

| Typ | Angelegt | Übersprungen | Warnungen |
|---|---|---|---|
| Freundschaften | 5'246 | 68 (66 Nickname ohne Konto, 2 mit sich selbst) | 7 |
| Bewertungen | 2'218 | 23 (bewertetes Mitglied ohne Konto) | 2 |
| Punktestatistiken | 1'940 | 24 (Nickname ohne Konto) | 24 |
| Umfragen | 1'068 | 2 (doppelte Stimme) | 3 |

Alle Warnungen (36) sind zusammengefasst „Nickname ohne Konto“ (gelöschte Altmitglieder) oder Hinweise auf Umfragen:
1 Umfrage mit fehlendem Thema (als Community-Umfrage importiert), 59 Themen mit Optionen ohne Umfragezeile (keine
Umfrage importiert, Bericht listet die Alt-IDs).

Bestand danach (Tabellenzeilen): Freundschaften 5'246 (davon bestätigt, Stufe ≥ 1: 4'663; mit offener Anfrage: 672),
Bewertungen 2'218, Statistiken 1'940, Umfragen 1'068 (41 an Forenthemen, 1'027 Community-Umfragen), Optionen 7'389,
Stimmen 28'376, Kommentare 3'348.

Zweiter Lauf: überall 0 angelegt, 0 aktualisiert (alle Zeilen unverändert/übersprungen: 5'314, 2'241, 1'964, 1'070).

**Zusatzschritt, der sich bei der Abnahme zeigte:** Die Mitglieder aus 2a waren vor der Migration von `activity_rate`
auf `decimal(6,3)` importiert worden, die Quote stand als ganze Zahl in der Datenbank. Erst ein erneuter Lauf
`stvc:import members --no-reindex` (416 aktualisiert, 0 angelegt, 1'531 unverändert; zurückgeholte und anonymisierte
Konten überschreibt er nie) brachte die Nachkommastellen. Vorher wichen 222 Konten allein deswegen um ≥ 2 Charakterpunkte
ab. Für den Livegang gilt: Mitglieder-Import nach der 2c-Migration (README).

### Startstand (`stvc:points-recalculate`)

Der Befehl rechnet für jedes der 1'947 nicht anonymisierten Altkonten die Charakterpunkte mit der Altformel zum
Zeitpunkt des letzten Logins (gespeicherte Altquote, Verwarnungsfenster 91 Tage relativ zum Login) und vergleicht sie mit
`charakterpunkte` des Altsystems. Die CSV (Alt-ID, alt, neu, Differenz) liegt unter `storage/app/points-report.csv`
und gehört nicht ins Repository.

| Stand | Gleich | Bis 1 % | Über 1 % |
|---|---|---|---|
| Erster Trockenlauf (vor dem Mitglieder-Nachlauf) | 1'268 | 67 | 612 |
| Nach dem Mitglieder-Nachlauf (massgebend) | 1'356 | 58 | 533 |

Grösste Abweichungen (Alt-ID: neu statt alt): 279: 98'324 statt 2'158; 379: 95'750 statt 122; 34: 2'935 statt 0;
1836: 2'421 statt 608; 752: 122 statt 1'904; 1151: 159 statt 1'926; 500: 0 statt 1'765; 648: 54 statt 1'819;
1039: 87 statt 1'852; danach zwölf Konten mit Differenz ±1'747 bis 1'748.

**Erklärung der abweichenden Konten (591 im Bericht, 592 in der Einzelauswertung, davon 4 Superuser):**

| Kategorie | Konten | Grösste Differenz | Erklärung |
|---|---|---|---|
| Superuser des Altsystems (E1) | 4 | 96'166 | 2'000'000 Altpunkte, die Altformel liefert 98'000 CP, im Altsystem steht ein veralteter Kleinwert; der Rang bleibt Superuser, in der Rangliste fehlen Admins ohnehin |
| Gespeicherter Altwert veraltet, Zähler stimmen mit den neuen Daten überein | 145 | 1'813 | Die Altformel, auf die Zähler desselben Altkontos angewendet, ergibt nicht den gespeicherten Wert (z. B. bei 1'747 = Bewertung 10 mit 0 gespeichert). Das Altsystem schrieb die Charakterpunkte nur bei einem Login (`bruecke.php`) und nicht neu, wenn danach Bewertung, Freunde oder Punkte anderer kamen. Der neue Wert ist der richtige |
| Veralteter Altwert und Zähler weichen ab | 154 | 2'935 | Wie oben, zusätzlich die Freundezähler (nächste Zeile) |
| Freundezähler im Altsystem zu hoch | 196 (Zähler allein ausschlaggebend) | 420 | `users.freunde` wird beim Beenden und beim Löschen von Mitgliedern nicht nachgeführt. In den Altdaten weicht der Zähler bei 355 Konten ab, **immer nach oben** (0 nach unten), gemessen an den eigenen Freundezeilen desselben Altsystems. Importiert sind die echten Zeilen (nicht die 66 mit gelöschten Mitgliedern) |
| Rundung ±1 | 92 | 1 | Aktivitätsquote auf 3 Stellen gerundet, Rundung der Formel |
| Bewertungszähler | 1 | 20 | `bewertungen`/`bewerter` im Altkonto weichen von den Bewertungszeilen ab (eine Bewertung bei der Zuordnung nicht übernommen) |

Verwarnungen, Familienpunkte und Bonuspunkte bildeten keine eigene Abweichungskategorie. Die Aktivitätsquote
bleibt nach dem Mitglieder-Nachlauf ohne Abweichung (vorher 222 Konten).

Rang beim Zurückholen: Die Rangänderungen wurden über den echten Zurückholen-Pfad (`ClaimAccount` →
`MemberStanding::refresh()` → `Ranks::for($cp, $user->rank)`) für alle 1'943 nicht zurückgeholten, nicht anonymisierten
Altkonten ohne Superuser simuliert (ohne zu speichern). `Ranks::for` fällt nie auf Kadett zurück, wenn das Konto
bereits einen anderen regulären Rang hält. Ergebnis: 13 Änderungen (7 Lieutenant → Fähnrich, 2 Lieutenant Commander →
Lieutenant, 2 Kadett → Fähnrich, 1 Captain → Fähnrich, 1 Commander → Lieutenant Commander), keine auf Kadett. Die
Aktivitätsquote wird beim Zurückholen aus den dann abgeschmolzenen Statistiken berechnet, nicht aus dem gespeicherten
Altwert; die Zahlen sind deshalb eine Momentaufnahme und hängen vom Zurückhol-Datum ab. **Das trifft nach E6 keinen:** Für nicht zurückgeholte Altkonten gelten Altwert und Altrang (nach dem Schreiben: 1'946 von 1'947
Rängen gleich dem Altrang, 1 Konto ohne Altrang, `character_points` bei allen 1'947 gleich dem Altwert). Der neue Wert
gilt erst beim Zurückholen.

Danach ohne `--dry-run` (zweimal, gleiche Zahlen, 1'948 Konten gespeichert, Team-Konto eingeschlossen) und
`stvc:points-daily` einmal („1 Mitglieder neu berechnet“). Punktebuchungen in `point_transactions`: 0 (der Start
bucht nichts). Zum Stand: 5 Konten mit Rang Superuser, höchster Wert eines Nicht-Superusers
9'685 Charakterpunkte, 866 Konten mit Charakterpunkten über 0.

### Sichtprüfung (Chromium headless, hell/dunkel, 1280 px und 375 px)

Geprüft wurden Rangliste, Umfragenübersicht, Community-Umfrage mit Kommentaren und Archivhinweis, ein Forenthema mit
Altumfrage (echte Daten) sowie, mit erfundenen Konten und Fabriken, ein Profil mit Freunden, Bewertung (Formular und
Meinungen) und Umfrage, `/konto/punkte` und `/konto/freunde`. Kein horizontales Scrollen, Hell/Dunkel konsistent,
Balken, Zähler, Tabs und Seitenzahlen auf 375 px lesbar, keine Layoutfehler gefunden. Beobachtet, nicht geändert:
`/umfragen` ist mit den Altdaten leer, weil sie nur Umfragen zurückgeholter Konten listet (Ruling-Folge, siehe
Global Constraints: Profile und Umfragen nicht zurückgeholter Konten erscheinen erst nach dem Zurückholen; die
Einzelseiten alter Community-Umfragen und die Forenumfragen laufen). Die Zahlenformate sind uneinheitlich
(`/konto/punkte` mit Apostroph, Profil mit Punkt), siehe offene Punkte.

## Entscheidungen E1–E11 (Auftraggeber/Controller, vor der Umsetzung)

- **E1 Admins** sammeln Punkte ohne Tageslimit, tragen den Sonderrang „Superuser“, ihre Charakterpunkte werden nicht berechnet, sie fehlen in der Rangliste.
- **E2 Abzug beim Löschen:** abgezogen wird, was für den Beitrag gebucht wurde; ohne Buchung `effectivePointsPerPost()` ohne Happy Hour; kein Boden bei 0, Statistik unverändert.
- **E3** Ausblenden, Zusammenfügen und Anonymisieren ändern keine Punkte; wer anonymisiert, behält sie; ein gelöschtes Konto verliert den Stand.
- **E4** Täglicher Besuch +5 beim ersten Seitenaufruf eines Kalendertags (bestätigte Mitglieder, ohne Happy Hour, Limit, Statistik).
- **E5** Abwesenheitsabzug (−50 pro Tag nach 72 Stunden ohne Login) wird nicht übernommen.
- **E6** Nicht zurückgeholte Altkonten bleiben eingefroren (Altwerte), `MemberStanding` rechnet erst nach dem Zurückholen.
- **E7** Bewertungen sind änderbar, die Meinung bleibt Pflicht, höchstens 1'000 Zeichen, Klartext.
- **E8** Umfrage-Punkte: +5 je Stimme in Community- und Forenumfragen.
- **E9** Prozentwerte der Forenumfragen beziehen sich auf die abgegebenen Stimmen; Schiffsrat-Mehrheit kommt mit Phase 4; `mehrheitsentscheidung` wird importiert und als Hinweis angezeigt.
- **E10** Freundschaft als eine Zeile je Paar mit `level` und `pending_by_id`.
- **E11** Themenbewertungen (`themen.bewertungen`) kommen nicht.

## Rulings während der Umsetzung (korrigierbar)

- R0-1 `activity_rate` wird `decimal(6,3)`, der Mitglieder-Import rundet auf 3 Stellen — Kosten: Nachlauf des Mitglieder-Imports nötig (siehe oben).
- R1-1 Concurrency-Test mit Seed 2'950 statt 2'960 — keine Kosten.
- R2-1 Plan-Fixture der Aktivitätsquote war falsch (Tag 16, Ergebnis 40,65) — keine Kosten.
- R4-1 `.vscode` nur aus dem Index genommen, Dateien bleiben, `.gitignore` unverändert — keine Kosten.
- R4-2 Nickname „rangliste“ bei Registrierung und Umbenennung gesperrt — Kosten: ein reservierter Name (gilt nicht für Import und Team-Befehl; in der Dev-DB 0 betroffen).
- R5-1 Abfragebudget der Themenseite 15 → 16 (Anfragenzähler) — Kosten: eine Abfrage pro Seite für Mitglieder.
- R9-1 Freundschaften, Bewertungen, Statistik werden create-only importiert; vorhandene Zuordnung → unverändert; lokal gelöschte Altdatensätze bleiben gelöscht; lokale Zeile ohne Zuordnung → Skip `lokal_vorhanden` mit Warnung — Kosten: Altänderungen nach dem ersten Import kommen nicht mehr an (vor dem Livegang trifft ein frischer Export auf ungeänderte Daten).
- R9-2 Nicknames ohne Konto werden auch bei Freunden und Bewertern gemeldet; `now()`-Fallback deterministisch.
- R10-1 Der Startstand-Vergleich nutzt die importierte Alt-Aktivitätsquote und das Verwarnungsfenster relativ zum letzten Login — Kosten: die Quote selbst wird im Bericht nicht geprüft (Unit-Tests decken die Formel).
- R11-1 Umfragen gelöschter Konten ohne `author_hidden` („Ehemaliges Mitglied“ liefert das anonymisierte Konto) — keine Kosten.
- R11-2 Bonuspunkt-Änderungen nur im Aktivitätsprotokoll, keine 0-Buchung — Kosten: im Relation Manager „Punktebuchungen“ nicht sichtbar.

## Hinweise für den Livegang (1d)

- Reihenfolge: `migrate --force`, `members awards` (nach der 2c-Migration), Forumtypen (2b), dann `friendships ratings point_statistics polls`, dann `stvc:points-recalculate --dry-run`, prüfen, ohne `--dry-run`, `stvc:points-daily`.
- Cron für den Scheduler (`schedule:run` jede Minute), sonst läuft der Tagesjob nicht.
- Nach dem Zurückholen eines Kontos rechnet `MemberStanding` Rang und Charakterpunkte neu: Aus einem Altrang kann dann ein anderer werden (Simulation des Zurückholen-Pfads: 13 von 1'943 Konten, davon 7 × Lieutenant → Fähnrich; keines fällt auf Kadett; Momentaufnahme, die Aktivitätsquote wird beim Zurückholen berechnet); bei der Kommunikation berücksichtigen.
- Zur Rangliste und zu den Profilen: Konten, die nie zurückgeholt werden, bleiben mit Altwerten in der Rangliste.

## Offene Punkte

Gruppiert, Auswahl aus den Reviews; keiner blockiert 2d.

- **Punkte und Umfragen (fachlich):** Löschen einer Umfrage storniert die Stimmpunkte nicht (E3-Linie: Löschen eines
  Beitrags storniert, einer Umfrage nicht); die 7-Tage-Regel für neue Umfragen lässt sich durch Löschen umgehen, und das
  Löschen befördert die ältere Umfrage wieder zur aktuellen (wieder abstimmbar, +5). Hard-Delete-Kaskaden stornieren
  keine Buchungen. Zum Gesamtreview markiert.
- **Robustheit:** Tagesbonus-Middleware (`AwardDailyVisit`) fängt Buchungsfehler nicht ab (Deadlock → Fehlerseite auf
  jeder Seite) und berührt `updated_at`; Deadlock-Risiko bei gleichzeitigen Erstanfragen/Erstbewertungen;
  `MemberStanding::refresh` läuft in der Stimm-Transaktion; Rate-Limit der Bewertungen ausserhalb der Transaktion;
  Bewertungen einzeln gelöscht, `refresh` pro Mitglied (Performance bei Massenlöschung); Doppel-Refresh.
- **Import:** Namensauflösung viermal dupliziert; Bewertungs-Dedupe auf Rohnamen; verwaiste `legacy_ids` nach
  Massenlöschungen; Optionen per Position; leerer Freundes-Nickname erzeugt Warnung „nickname:“; Grabstein hängt an der
  Alt-ID des Paars; Reservierung „rangliste“ greift nicht im Import und im Team-Befehl; Annehmen einer Stufe-5-Zeile
  mit offener Anfrage (Service-Grenze) nicht geprüft; 59 Themen mit Umfrageoptionen ohne Umfragezeile (nicht importiert).
- **Neuberechnungsbefehl:** `fopen`-Warnung bei nicht beschreibbarem Pfad; `fclose` nicht in `finally`; Testlücken
  (Verwarnung nach letztem Login, zweiter Lauf, Top-20-Reihenfolge, Ausgabezeile).
- **Darstellung:** Zahlenformate uneinheitlich (Profil „12.345“, Punkteseite „12'350“, Forum `ForumFormat`);
  Gewichte und Happy-Hour-Text hart in `points.blade`; Periodenschlüssel in Controller und `rollTo` dupliziert;
  „Archiviert“ bei Umfragen nicht zurückgeholter oder anonymisierter Autoren; keine Unterscheidung für unbestätigte
  Mitglieder bei Bewertungen; Abstimmendenliste unbegrenzt; Prozentwerte summieren nicht immer 100; doppelter `title`;
  `aria-describedby` leer; `/umfragen` ist mit den Altdaten leer bis zum Zurückholen der Autoren.
- **Freundschaften:** falsche Meldung nach Unique-Kollision; toter Code `otherId`/`isPending`; Fokus nach Bestätigung;
  fehlende int-Casts; Nickname, der auf „/freunde“ endet, kollidiert mit der Route.
- **Backend:** Relation Manager „Punktebuchungen“ prüft `hasRole` statt `isForumAdmin`; Bonus-Refresh mit hydriertem
  Datensatz statt gesperrter Zeile.
- **Tests und Werkzeuge:** Pint formatiert die Legacy-Fixtures unter `tests/Fixtures/Legacy/public_html/` um (nach
  `composer check` mit `git checkout` zurücksetzen oder in `pint.json` ausschliessen); Race-Tests sind sequentielle
  Simulationen; mehrere schwache Assertions und Testlücken (Stimme während Bearbeitung, eingeschränktes Forum,
  Abfragezähler `/konto/punkte`, `PollPolicy::comment` unbenutzt, Gast-Guard in `confirmDelete`).
- **Daten:** `users.freunde` und `bewertungen`/`bewerter` des Altsystems sind nicht verlässlich (Zähler zu hoch); die
  neuen Werte stützen sich auf die Zeilen. Der Altrang „Fähnrich“ steht bei 66 Konten unter der Schwelle von 2'000 CP
  (Rang im Altsystem separat gespeichert); sie behalten beim Zurückholen den Rang Fähnrich (`Ranks::for` stuft nicht auf Kadett zurück).
