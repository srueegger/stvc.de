# Phase 2c – Punkte, Ränge, Freunde, Bewertungen und Umfragen: Implementierungsplan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Das alte Punkte- und Rangsystem des STVC läuft auf stvc.de weiter. Mitglieder sammeln Punkte für Beiträge, Kommentare, Umfragen und den täglichen Besuch. Der Rang ergibt sich aus den Charakterpunkten, in die Aktivitätsquote, Freunde, Bewertungen, Bonuspunkte und Verwarnungen einfliessen. Dazu kommen Freundschaften mit Stufen, Bewertungen anderer Mitglieder, Umfragen in Forenthemen und in der Community, eine Rangliste mit Wochen-, Monats- und Jahrespunkten sowie Punktekorrekturen im Backend. Alle Altdaten werden importiert.

**Architecture:**
- Eigene Domäne `app/Points/` für Buchungen, Formel, Rang und Tagesjob. Freunde, Bewertungen und Umfragen liegen unter `app/Community/` (`Friends/`, `Ratings/`, `Polls/`), ihre Modelle in `app/Models/`.
- **Jede Punktebewegung ist eine Buchung** in `point_transactions`: Grund, Betrag, Bezug (z. B. der Forenbeitrag), zählt fürs Tageslimit ja/nein. `users.points` ist die laufende Summe und wird in derselben Transaktion geändert. Das Tageslimit ergibt sich aus den Buchungen des Tages, das alte Textfeld `punktebegrenzung` entfällt. Löscht jemand einen Beitrag, wird genau die Buchung zu diesem Beitrag rückgängig gemacht.
- **Stand eines Mitglieds** (`activity_rate`, `character_points`, `rank`) steht denormalisiert am Mitglied. `MemberStanding::refresh()` berechnet ihn neu: sofort nach jeder Buchung, Freundschafts-, Bewertungs- oder Verwarnungsänderung und im Tagesjob. Der Altcode rechnete nur beim Laden der Brücke.
- Ein **Tagesjob** (`stvc:points-daily`, Scheduler 00:05 Europe/Berlin) ersetzt die alte Tageswartung der Brücke: Perioden der Statistik weiterschalten, Vorperioden abschmelzen, alte Verwarnungen ungültig setzen und den Stand aller aktiven Mitglieder neu berechnen.
- Lesen über Controller und Blade, Schreiben über Livewire wie in 2b. Die Gestaltung folgt dem Forenstil aus PR #16: Tafeln mit Akzentlinie, `forum-badge`, `x-forum.avatar`, Heroicons.

**Tech Stack:** Laravel 13, Livewire, Filament 5, spatie/permission, spatie/laravel-activitylog, Pest 4 mit Browser-Tests, Tailwind 4.

**Spec:** `docs/superpowers/specs/2026-12-12-phase2-community-design.md`, Abschnitte „Punkte und Ränge (2c)“, „Präzisierungen nach dem Builder-Check“ und „Rahmenbedingungen“. Schnittstellen: `docs/superpowers/notes/2026-12-12-phase2a-uebergaben.md` und `docs/superpowers/notes/2026-12-13-phase2b-uebergaben.md`. Muster: `docs/superpowers/plans/2026-12-13-phase2b-forum.md`.

**Bestandsaufnahme des Altsystems** (Altcode unter `DATEN/legacy/homedir/public_html/community/`, Dumps unter `DATEN/legacy/mysql/`, ohne Personendaten):

- **Punkte pro Aktion** (`punktesystem.php`):
  - Umfrage-Stimme 5 (nur Community-Umfragen), Artikelkommentar 30, Forenbeitrag = `themen.punkteproeintrag`, wobei -1 = 50.
  - TrekBay und Empfehlen gehören zu Phase 3/4.
  - Täglicher Besuch +5, einmal pro Kalendertag, ohne Happy Hour, ohne Limit, ohne Statistik (`bruecke.php:87-93`).
- **Happy Hour:** Montag bis Samstag, Stunde 12 bis 16 einschliesslich (also 12:00:00–16:59:59), Punkte ×2. Sie wird vor dem Limit angewendet.
- **Tageslimit:** Die Summe der Aktionspunkte des Tages darf 3'000 nicht übersteigen. Würde eine Buchung darüber gehen, entfällt sie ganz (alles oder nichts; genau 3'000 ist erlaubt). Der Superuser bekam im Altcode gar keine Punkte.
- **Abzüge:** Ein gelöschter Beitrag kostete im Code −1'000, auf der Regelseite stand −250. Abzüge haben keinen Boden bei 0.
- **Charakterpunkte** (`bruecke.php:38-80`):
  ```
  punkte' = punkte + familiepunkte (mindestens 1)
  bewertung = Summe der Bewertungen / Anzahl Bewerter (Float, 0 ohne Bewerter)
  delikte = Anzahl gültiger Verwarnungen × 5000
  CP = round((punkte'/51 + aktivitaetsquote*51 + freunde*100 + bewertung*1000 + bonuspunkte*500 − delikte) / 5.7238)
  ```
  - `freunde` = Anzahl bestätigter Freundschaften (Stufe ≥ 1).
  - Verwarnungen sind 91 Tage gültig (`gueltig=0`, wenn `zeit < jetzt − 7'862'400`).
  - Nicht berechnet für Superuser und Berater.
- **Ränge:** Fähnrich 2'000–3'999, Lieutenant 4'000–5'999, Lieutenant Commander 6'000–7'999, Commander 8'000–9'999, Captain ab 10'000. Unter 2'000 gibt es keinen Zweig: Wer einmal aufgestiegen ist, fällt nie mehr auf Kadett zurück. Neue Mitglieder starten als Kadett. „Superuser“ ist ein Sonderrang.
- **Aktivitätsquote** (`includes/aktivitaetsquote.php`):
  - `tage` = gerundete Tage seit der Registrierung; bei `tage` ≤ 1 ist die Quote 0.
  - Woche = (k_punkte + punkte_vorwoche) / (1000 × Wochentag, Mo=1…So=7) × 100
  - Monat = (m_punkte + punkte_vormonat) / (1000 × Tag des Monats) × 100
  - Jahr = (j_punkte + punkte_vorjahr) / (1000 × max(1, Tag des Jahres 0-basiert)) × 100
  - Gesamt = (punkte / tage) / 1000 × 100
  - Jeder Teil wird auf 100 gekappt. Quote = 0,5·Woche + 0,25·Monat + 0,15·Jahr + 0,1·Gesamt, begrenzt auf 0–100, als Float.
- **Statistik `punktestatistiken`** (eine Zeile je Mitglied): `kalenderwoche`, `k_punkte`, `punkte_vorwoche`, `monat`, `m_punkte`, `punkte_vormonat`, `jahr`, `j_punkte`, `punkte_vorjahr`.
  - Tageswartung: Alle `punkte_vor*` sinken um 1'000 (nicht unter 0).
  - Bei einem Wechsel von ISO-Woche, Monat oder Jahr: `vor += laufend`, `laufend = 0`.
  - Die Rangliste zeigt die 50 besten nach Charakterpunkten ohne Superuser.
  - Wochen-, Monats- und Jahreslisten gab es nicht. Die Spec verlangt sie.
- **Freunde** (`freunde`, 10'039 Zeilen, eine Zeile je Richtung):
  - Anfrage = Stufe 0, offen. Zustimmung = Stufe 1 auf beiden Zeilen.
  - „Vertiefen“ fragt Stufe +1 an, bis höchstens 5; die andere Seite stimmt zu. Ablehnen behält die bisherige Stufe. Beenden löscht die Freundschaft. Es gibt keinen Schritt zurück.
  - Stufennamen: 1 Freundschaft, 2 Lockere Freundschaft, 3 Gute Freundschaft, 4 Enge Freundschaft, 5 Tiefste Freundschaft. Bandfarben: weiss, gelb, grün, blau, rot.
- **Bewertungen** (`bewertungen`, 2'241 Zeilen):
  - Felder: Bewerteter, Autor, Meinung (Pflicht, ≤ 1'000 Zeichen), Punkte 1–10.
  - Eine Bewertung je Paar. Keine Selbstbewertung, keine Bewertung eines Superusers, im Altcode nicht änderbar.
  - Das Profil zeigt `round(Summe / Anzahl)` mit Bild und „N Meinungen“ sowie die Meinungen, 10 pro Seite, neueste zuerst.
  - Stufennamen (`bewertungen_bezeichnungen`): 1 Grauenhaft, 2 Zwielichtig, 3 Egoistisch, 4 Launisch, 5 Ganz OK, 6 Nett, 7 Freundlich, 8 Liebenswert, 9 Vorbildlich, 10 Perfekt.
- **Umfragen** (Datenbank `stvcumfragen`, alle Tabellen latin1, Freitexte `rawurlencode`):
  - Tabellen: `umfragen` (1'068, davon 42 mit `forum_thema_id`), `optionen` (7'387, Zähler `zustimmungen`, `mehrheitsentscheidung`), `abstimmungen` (32'589), `kommentare` (3'620, ≤ 255 Zeichen).
  - **Community-Umfragen:**
    - Jedes Mitglied hat genau eine aktuelle Umfrage, nämlich seine neueste. Ältere stehen im Archiv, nur lesend.
    - Anlegen: höchstens eine pro 7 Tage, 2–20 Optionen, Einfachauswahl, wahlweise mit öffentlicher Liste der Abstimmenden (`offenlegung`).
    - Bearbeiten und Löschen nur, solange noch niemand abgestimmt hat.
    - Abstimmen: nicht in der eigenen Umfrage, eine Stimme, nicht änderbar, +5 Punkte.
    - Ergebnis nach der Stimme oder über „Ergebnis anzeigen“.
    - Kommentare schreiben angemeldete Mitglieder.
  - **Forenumfragen:**
    - Nur in Foren mit `umfragen_erlauben`. Die Umfrage entsteht mit dem Thema, mit 2–10 Optionen.
    - Sie endet 7 Tage nach dem Anlegen und nur, solange das Thema offen ist. Keine Punkte.
    - `themen.umfrageoptionen` > 0 bei 100 Themen, aber nur 42 Umfragen haben eine Verknüpfung. Der Rest hat keine Umfragezeile.

## Entscheidungen, wo Altcode und Spec auseinandergehen

Diese Calls treffe ich hier. Sie gelten, solange der Auftraggeber nichts anderes sagt. Jeder steht in der Übergabenotiz (Task 12).

- **E1 Admins:** Admins (`isForumAdmin()`) sammeln Punkte ohne Tageslimit, wie die Spec sagt. Sie tragen den Sonderrang „Superuser“, ihre Charakterpunkte werden nicht berechnet, und sie fehlen in der Rangliste wie im Altsystem.
- **E2 Abzug beim Löschen:** Abgezogen wird genau, was für den Beitrag gebucht wurde (Spec), nicht −1'000. Bei importierten Beiträgen ohne Buchung wird `effectivePointsPerPost()` ohne Happy Hour abgezogen. Kein Boden bei 0, Statistik bleibt unverändert, wie im Altsystem.
- **E3 Ausblenden, Zusammenfügen, Anonymisieren** eines Beitrags ändern keine Punkte. Wer seine Beiträge anonymisiert, behält seine Punkte. Wird ein ganzes Konto gelöscht, verfällt mit dem Profil auch der Stand.
- **E4 Täglicher Besuch +5** wird übernommen. Gebucht wird beim ersten Seitenaufruf eines Kalendertags durch ein bestätigtes Mitglied, ohne Happy Hour, Limit und Statistik.
- **E5 Abwesenheitsabzug** (−50 pro Tag nach 72 Stunden ohne Login) wird **nicht** übernommen. Er stand nicht in der Spec, und er würde die Punkte der rund 1'900 Altkonten, die seit Jahren nicht eingeloggt waren, Tag für Tag aufzehren.
- **E6 Stand nicht zurückgeholter Altkonten** bleibt eingefroren: Für sie gelten die importierten Werte, also `character_points` = Altwert und `rank` = Altrang. Erst mit dem Zurückholen rechnet `MemberStanding` für sie. Sonst würde die heutige Aktivitätsquote von 0 alte Ränge herabsetzen.
- **E7 Bewertungen sind änderbar** (Spec), die Meinung bleibt Pflicht (Altcode), höchstens 1'000 Zeichen, Klartext.
- **E8 Umfrage-Punkte:** +5 für jede Stimme in Community- und Forenumfragen. Die Spec unterscheidet nicht, der Altcode gab sie nur für Community-Umfragen.
- **E9 Prozentwerte der Forenumfragen** beziehen sich auf die abgegebenen Stimmen. Die alte Schiffsrat-Mehrheit (51 % der Aktiven) kommt mit dem Schiffsrat in Phase 4. `mehrheitsentscheidung` wird importiert und als Hinweis „Absolute Mehrheit nötig“ angezeigt.
- **E10 Freundschaft** wird als eine Zeile je Paar gespeichert statt einer je Richtung, mit `level` und `pending_by_id` für die offene Anfrage. Im Altsystem tragen beide Richtungen dieselbe Stufe.
- **E11 Themenbewertungen** (`themen.bewertungen`) gehören nicht zur Spec von 2c und kommen nicht.

## Global Constraints

**Qualität und Werkzeuge**
- Alles über ddev. Vor jedem Commit `timeout 900 ddev composer check` grün: Pint, Larastan Stufe 6 mit 0 Fehlern, Unit/Feature, Browser.
- Testläufe immer mit `timeout`. Hängt ein Lauf, `storage/logs/shots/cleanup.sh` im Container ausführen (beendet verwaiste Pest- und Playwright-Prozesse und Verbindungen zur Testdatenbank).
- Testhelfer bekommen eindeutige Präfixe (`pointsTest…`, `friendsTest…`, `ratingsTest…`, `pollsTest…`).
- Nie `migrate:fresh`, `db:wipe` oder `--seed` auf der Dev-Datenbank: Sie enthält die echten Altmitglieder. Nur `migrate --force`.

**Commits**
- Deutsche Commit-Nachrichten, ohne Hinweis auf KI oder Claude, ohne Co-Authored-By.
- Signiert über 1Password: Hängt die Signatur, einmal wiederholen. Scheitert sie erneut, stoppen und alles gestaged lassen. Nie `--no-gpg-sign`.

**Daten und Datenschutz**
- Nichts aus `DATEN/` ins Repo. Der Altcode darf gelesen werden.
- Keine Personendaten von Altmitgliedern (Nicknames, Meinungen, Umfragetexte, Kommentare) in Tests, Fixtures, Doku oder Notizen. Testdaten nur aus Factories bzw. erfundenen Fixture-Zeilen.
- Mitgliederrechte prüfen immer `User::isVerifiedMember()`, nie nur „angemeldet“.
- Freundschaftsanfragen, die Liste der Punktebuchungen und die Aktivitätsquote im Detail sind nur für das Mitglied selbst sichtbar. Öffentlich im Profil: Rang, Charakterpunkte, Punkte, Freunde (bestätigte), Bewertung mit Meinungen.
- Profile nicht zurückgeholter Altkonten zeigen weiterhin nur Nickname, Rang, Mitglied seit und Forenbeiträge (2a). Freunde, Bewertungen und Umfragen erscheinen erst nach dem Zurückholen. Mit nicht zurückgeholten Konten kann man nicht befreundet sein, sie nicht bewerten und nicht in ihren Umfragen abstimmen.

**Ausgabe und Darstellung**
- Freitexte (Meinung, Kommentar, Umfragetitel, Optionen) sind Klartext und werden escaped ausgegeben (`{{ }}`), Zeilenumbrüche über `whitespace-pre-line`.
- Alle neuen Seiten ab 375 px voll bedienbar, hell und dunkel. `assertAccessible()` für jede neue Seite in beiden Modi und mobil.
- Sprache der Oberfläche: Deutsch, Du-Form. Zahlen mit `App\View\ForumFormat::count()`.
- Neue Routen-Präfixe (`umfragen`, `rangliste`) kommen in `Page::RESERVED_SLUGS` **und** `RedirectResolver::SITE_PREFIXES`.
- Gestaltung im Stil des Forums (PR #16). Neue CSS-Klassen bekommen Präfixe (`points-…`, `friends-…`, `rating-…`, `poll-…`) in `resources/css/app.css`.

**Werte** (in `config('stvc.points')`, einzige Quelle):
- `forum_post` 50 (Standard, sonst `effectivePointsPerPost()`), `article_comment` 30, `poll_vote` 5, `daily_visit` 5.
- `happy_hour`: Tage 1–6 (ISO, Mo–Sa), Stunden 12–16 einschliesslich, Faktor 2.
- `daily_limit` 3000.
- Ränge `[0 => 'Kadett', 2000 => 'Fähnrich', 4000 => 'Lieutenant', 6000 => 'Lieutenant Commander', 8000 => 'Commander', 10000 => 'Captain']`, Sonderrang `Superuser`.
- Formel: Divisor 5.7238, Verwarnung 5000, Gültigkeit der Verwarnung 91 Tage, Abschmelzen 1000 pro Tag, Maximalaktivität 1000 pro Tag.
- Seitengrössen: Rangliste 50, Meinungen 10, Umfragen 20, Kommentare 20.

**Import**
- Idempotent über `legacy_ids` bzw. Alt-ID wie in 2b. Nickname-Zuordnung nur über `LegacyNickname::resolve()`. Nicht zugeordnete Nicknames werden gezählt und mit `warnUnresolvedNicknames()` gemeldet.
- Freitexte dekodieren: `rawurldecode`, dann Windows-1252 nach UTF-8, dann Entities (`LegacyForumText::decode()` kann das bereits).
- Neue Verbindung `legacy_polls` (Datenbank `legacy_stvcumfragen`, Präfix für Tests wie die anderen).

## Review Focus

1. **Gleichzeitige Buchungen am Tageslimit.** Zwei Beiträge im selben Moment bei 2'960 Tagespunkten dürfen nicht beide gebucht werden. Erwartet: Die Buchung sperrt die Mitgliederzeile (`lockForUpdate`) und prüft das Limit innerhalb der Transaktion. Test in Task 1.
2. **Grenzen der Happy Hour und des Tages.** Erwartet: 16:59:59 an einem Samstag wird verdoppelt, 17:00:00 nicht, Sonntag 13:00 nicht. Um 23:59 und 00:00 gehören die Buchungen zu verschiedenen Tageslimits. Massgeblich ist Europe/Berlin, auch wenn der Server in UTC läuft. Tests in Task 1.
3. **Löschen nach Happy Hour oder mit verpasstem Limit.** Erwartet:
   - Ein Beitrag, der zur Happy Hour 100 Punkte brachte, kostet beim Löschen genau 100.
   - Ein Beitrag, der wegen des Limits 0 Punkte brachte, kostet 0.
   - Wird derselbe Beitrag zweimal als gelöscht gemeldet, wird nur einmal abgezogen.

   Tests in Task 3.
4. **Freundschaften und Bewertungen über Kontogrenzen.** Erwartet:
   - Eine Anfrage an sich selbst, an ein nicht zurückgeholtes Altkonto oder an ein anonymisiertes Konto wird abgewiesen.
   - Ebenso eine zweite Anfrage, solange eine offen ist.
   - Eine Bewertung eines Admins wird abgewiesen.
   - Löscht ein Mitglied sein Konto, verschwinden seine Freundschaften und abgegebenen Bewertungen, und der Stand der Betroffenen wird neu berechnet.

   Tests in Task 5, 6 und 11.
5. **Umfragen nach Ablauf und in geschlossenen Themen.** Erwartet: Eine Stimme nach 7 Tagen, in einem geschlossenen Thema, in der eigenen Umfrage, eine zweite Stimme oder eine Option aus einer anderen Umfrage wird abgewiesen und bucht keine Punkte. Das Ergebnis bleibt sichtbar. Tests in Task 7 und 8.

---

### Task 1: Punktebuchungen, Happy Hour und Tageslimit

**Files:**
- Create:
  - Migration `database/migrations/2026_12_14_100000_create_points_tables.php`
  - `app/Points/PointReason.php`, `app/Points/HappyHour.php`, `app/Points/Points.php`
  - `app/Models/PointTransaction.php`, `app/Models/PointStatistic.php` mit Factories
- Modify: `app/Models/User.php`, `config/stvc.php` (Abschnitt `points`, Werte aus den Global Constraints)
- Test: `tests/Unit/Points/HappyHourTest.php`, `tests/Feature/Points/PointsTest.php`

**Interfaces:**
- Produces:
  - **`point_transactions`:**
    - `id`, `user_id`, `reason` (`PointReason`), `amount` int (vorzeichenbehaftet).
    - `base_amount` int, `happy_hour` bool, `counts_toward_limit` bool.
    - `subject_type`/`subject_id` nullable (morph).
    - `reverses_id` nullable (Storno-Buchung zeigt auf die Ursprungsbuchung, unique).
    - `by_id` nullable, `note` nullable string(255), `created_at`.
    - Index (`user_id`, `created_at`).
  - **`point_statistics`:**
    - `user_id` unique.
    - Laufende Perioden: `week` char(8) (`o-\WW`, ISO), `week_points`, `month` char(7) (`Y-m`), `month_points`, `year` smallint, `year_points`.
    - Vorperioden: `prev_week_points`, `prev_month_points`, `prev_year_points`.
    - Alle Punktefelder int, Standard 0, timestamps.
  - **`users`:**
    - `activity_rate` wird `decimal(6,3)`, Standard 0.
    - Neu: `character_points` int, Standard 0; `rank` string(30) nullable; `last_visit_bonus_on` date nullable.
  - **`enum PointReason: string`:** `ForumPost = 'forum_post'`, `ArticleComment = 'article_comment'`, `PollVote = 'poll_vote'`, `DailyVisit = 'daily_visit'`, `Reversal = 'reversal'`, `Adjustment = 'adjustment'`, `Bonus = 'bonus'`. Dazu `label(): string` (deutsch) und `countsTowardLimit(): bool` (nur die ersten drei).
  - `HappyHour::applies(CarbonInterface $at): bool`, rechnet in `config('app.timezone')`.
  - `Points::award(User $user, PointReason $reason, int $base, ?Model $subject = null): ?PointTransaction`:
    - Verdoppelt in der Happy Hour (nur Gründe mit `countsTowardLimit()`).
    - Bucht nichts (`null`), wenn die Tagessumme der limitierten Buchungen plus Betrag > `daily_limit`, ausser bei `isForumAdmin()`.
    - Bucht nichts bei `$base <= 0` oder wenn das Mitglied kein `isVerifiedMember()` ist.
    - Läuft in einer Transaktion mit `lockForUpdate` auf die Mitgliederzeile und erhöht `users.points`.
    - Limitierte Gründe erhöhen zusätzlich `week_points`, `month_points` und `year_points` (legt die Statistikzeile an und schaltet Perioden weiter, siehe `PointStatistic::rollTo()`).
  - `Points::reverse(Model $subject, PointReason $reason, ?User $by, ?int $fallback = null): ?PointTransaction`:
    - Storniert die eine Buchung zu `$subject` und `$reason` mit dem Gegenbetrag und `reverses_id`, einmalig.
    - Ohne Ursprungsbuchung bucht sie `-$fallback` (wenn gesetzt) auf den Autor, ebenfalls nur einmal je Subjekt; Marker ist eine `Reversal`-Buchung mit demselben Subjekt.
    - Statistik bleibt unverändert, kein Boden bei 0.
  - `Points::adjust(User $user, int $amount, PointReason $reason, ?User $by, string $note, bool $statistics = false): PointTransaction` für Backend, Bonus und täglichen Besuch: ohne Limit, ohne Happy Hour. Mit `$statistics` werden auch die Statistik-Perioden geändert (Backend-Korrektur wie Altcode `punkteerhoehen.php`).
  - `PointStatistic::rollTo(CarbonInterface $now): void`: Wechselt Woche, Monat oder Jahr, dann gilt `prev += laufend` (nicht unter 0) und `laufend = 0`. Beim Jahreswechsel werden alle drei Perioden geschaltet.
  - Nach jeder Buchung wird `MemberStanding::refresh()` (Task 2) aufgerufen; bis Task 2 existiert, steht dort ein Hook `Points::$afterBooking` als `?Closure`.
  - Die Migration ändert `users.points` auf `integer` (vorzeichenbehaftet), weil Abzüge keinen Boden haben (E2).

- [ ] **Step 1: Failing tests schreiben**
  - `HappyHourTest`:
    - Samstag 12:00:00 und 16:59:59 → true; 11:59:59, 17:00:00 und Sonntag 13:00 → false.
    - Montag 2026-12-14 13:00 Europe/Berlin, übergeben als UTC 12:00 → true.
  - `PointsTest`:
    - `it awards 50 points for a forum post outside happy hour` → `amount` 50, `users.points` +50, Statistik +50 in Woche, Monat und Jahr.
    - `it doubles in happy hour` → 100, `happy_hour` true, `base_amount` 50.
    - `it skips a booking that would exceed the daily limit` → bei 2'960 Tagespunkten bucht ein Beitrag mit 50 nichts; 2'950 + 50 = 3'000 wird gebucht.
    - `it resets the limit at midnight Europe/Berlin` → 23:59 und 00:00 getrennt.
    - `it does not limit forum admins`.
    - `it awards nothing to unverified or anonymized members`.
    - `it never books twice under concurrency` → zwei `award` hintereinander auf frisch geladenen Instanzen bei 2'960 buchen nur einen.
    - `it reverses exactly the booked amount once` → 100 gebucht, `reverse` zweimal ergibt genau eine Gegenbuchung −100.
    - `it reverses a fallback for legacy subjects without booking` → `reverse(..., fallback: 50)` bucht −50 einmal.
    - `it does not floor points at zero` → 20 Punkte, Storno −50 ergibt −30.
    - `it rolls statistics into the previous period on a new week, month and year`.
- [ ] **Step 2: Tests laufen lassen, sie scheitern.** `timeout 300 ddev exec vendor/bin/pest tests/Unit/Points tests/Feature/Points` → FAIL (Klassen fehlen).
- [ ] **Step 3: Migration, Enum, Modelle und `Points` umsetzen** wie in den Interfaces. `config('stvc.points')` mit allen Werten aus den Global Constraints.
- [ ] **Step 4: Tests grün.** Gleicher Befehl → PASS.
- [ ] **Step 5: Commit** `Punkte: Buchungen mit Happy Hour, Tageslimit und Statistik`

### Task 2: Aktivitätsquote, Charakterpunkte und Rang

**Files:**
- Create: `app/Points/ActivityRate.php`, `app/Points/CharacterPoints.php`, `app/Points/Ranks.php`, `app/Points/MemberStanding.php`
- Modify:
  - `app/Points/Points.php` (Hook durch direkten Aufruf ersetzen)
  - `app/Members/ProfilePresenter.php` (`rank()`)
  - `resources/views/components/site/user-menu.blade.php`
  - `app/Http/Controllers/Site/MemberIndexController.php` (Sortierung „rang“ nach `character_points`)
  - `app/Filament/Resources/Members/Tables/MembersTable.php` (Spalten `rank`, `character_points`)
  - `app/Members/ClaimAccount.php` (nach dem Zurückholen `MemberStanding::refresh()`)
- Test: `tests/Unit/Points/ActivityRateTest.php`, `tests/Unit/Points/CharacterPointsTest.php`, `tests/Feature/Points/MemberStandingTest.php`

**Interfaces:**
- Consumes: `PointStatistic`, `MemberWarning` (`is_active`, `issued_at`), Freundschaften und Bewertungen über die Methoden `User::confirmedFriendsCount(): int` und `User::ratingAverage(): ?float`. Beide entstehen hier als Stubs, die 0 bzw. `null` liefern; Task 5 und 6 füllen sie.
- Produces:
  - `ActivityRate::calculate(int $points, CarbonInterface $registeredAt, ?PointStatistic $stats, CarbonInterface $now): float` gibt 0–100 zurück, Formel aus der Bestandsaufnahme. `ActivityRate::parts(...): array{week: float, month: float, year: float, total: float}` liefert die Teile fürs Profil.
  - `CharacterPoints::calculate(User $user, float $activityRate): int`:
    - Formel aus der Bestandsaufnahme mit `points + family_points` (mindestens 1).
    - `confirmedFriendsCount()`, `ratingAverage() ?? 0`, `bonus_points`.
    - Verwarnungen: Anzahl mit `is_active` und `issued_at >= now − 91 Tage`, mal 5000.
    - Ergebnis mit PHP `round()`.
  - `Ranks::for(int $characterPoints, ?string $current): string`:
    - Höchster Rang, dessen Schwelle erreicht ist.
    - Liegt das Ergebnis bei Kadett und `$current` ist ein anderer regulärer Rang, bleibt `$current` (kein Rückfall, Altcode).
    - `Ranks::SUPERUSER = 'Superuser'`.
  - `MemberStanding::refresh(User $user): void`:
    - Admins (`isForumAdmin()`) bekommen `rank` = Superuser und behalten `character_points`.
    - Nicht zurückgeholte Altkonten bleiben unverändert (E6).
    - Sonst wird `activity_rate` → `character_points` → `rank` gespeichert, ohne Model-Events (`saveQuietly`).
  - `ProfilePresenter::rank(User $user): string` gibt `rank` zurück, bei nicht zurückgeholten Altkonten `legacy_rank`, sonst Kadett.

- [ ] **Step 1: Failing tests schreiben**
  - `ActivityRateTest`:
    - `it is zero for members registered one day ago or less`.
    - `it weights week month year and total 0.5 0.25 0.15 0.1` → Fixwerte: Mittwoch 2026-12-16, 15. Tag des Monats, Tag 349 des Jahres. Mit k=1'500, vorwoche=0, m=7'500, vormonat=0, j=50'000, vorjahr=0, punkte=100'000, Registrierung vor 1'000 Tagen ergibt sich Woche 50, Monat 50, Jahr ≈ 14,33, Gesamt 10, Quote ≈ 40,15 (Delta 0,01).
    - `it caps each part at 100`.
    - `it counts sunday as day 7 and january first as day 1`.
  - `CharacterPointsTest`:
    - `it applies the legacy formula` → points 51'000, family 0, Quote 50, Freunde 3, Bewertung 7,5, Bonus 2, keine Verwarnung ergibt round((1000 + 2550 + 300 + 7500 + 1000) / 5.7238) = 2158.
    - `it counts a warning younger than 91 days as minus 5000 and ignores older or inactive ones`.
    - `it uses one point when points plus family points are zero or negative`.
  - `MemberStandingTest`:
    - `it promotes to Fähnrich at 2000 character points`.
    - `it never demotes back to Kadett but demotes between higher ranks` (Captain → Commander ja, Fähnrich → Kadett nein).
    - `it marks admins as Superuser`.
    - `it leaves unclaimed legacy accounts untouched`.
    - `it refreshes after each booking`.
    - `it recalculates when a legacy account is claimed`.
    - `the profile and the user menu show the new rank`.
- [ ] **Step 2: Tests laufen lassen, sie scheitern.** `timeout 300 ddev exec vendor/bin/pest tests/Unit/Points tests/Feature/Points` → FAIL.
- [ ] **Step 3: Klassen umsetzen und die Anzeigen umstellen.** In `MemberIndexController` sortiert „rang“ nach `character_points`, Admins zuletzt.
- [ ] **Step 4: Tests grün,** dazu `tests/Feature/Members` (bestehende Rangerwartungen anpassen, wo sie `legacy_rank` voraussetzen).
- [ ] **Step 5: Commit** `Punkte: Aktivitätsquote, Charakterpunkte und Rang nach dem alten System`

### Task 3: Punkte für Forenbeiträge, täglicher Besuch und Tagesjob

**Files:**
- Create:
  - `app/Points/Listeners/AwardForumPostPoints.php`, `app/Points/Listeners/ReverseForumPostPoints.php`
  - `app/Http/Middleware/AwardDailyVisit.php`
  - `app/Console/Commands/PointsDailyCommand.php`
- Modify: `bootstrap/app.php` (Middleware in der Web-Gruppe nach `TouchLastSeen`), `routes/console.php` (Schedule), `app/Providers/AppServiceProvider.php` (Listener)
- Test: `tests/Feature/Points/ForumPointsTest.php`, `tests/Feature/Points/DailyVisitTest.php`, `tests/Feature/Points/PointsDailyCommandTest.php`

**Interfaces:**
- Consumes: `ForumPostCreated`, `ForumPostDeleted` (2b), `ForumThread::effectivePointsPerPost()`, `Points` aus Task 1, `MemberStanding` aus Task 2.
- Produces:
  - `ForumPostCreated` → `Points::award($post->author, ForumPost, $post->thread->effectivePointsPerPost(), $post)`, nur wenn der Beitrag einen Autor hat.
  - `ForumPostDeleted` → `Points::reverse($post, ForumPost, $by, fallback: $post->is_legacy ? effectivePointsPerPost() : null)` (E2).
  - Das Event wird nach dem Commit verarbeitet (`ShouldHandleEventsAfterCommit`), synchron.
  - `AwardDailyVisit`: Gilt nur für bestätigte Mitglieder und nur, wenn `last_visit_bonus_on` ≠ heute.
    - Setzt `last_visit_bonus_on` über ein bedingtes Update (`where last_visit_bonus_on is null or < today`), damit gleichzeitige Anfragen nicht doppelt buchen.
    - Danach folgt `Points::adjust($user, 5, DailyVisit, null, 'Täglicher Besuch')` ohne Statistik.
  - `stvc:points-daily`, geplant `dailyAt('00:05')`, `withoutOverlapping()`:
    1. Alle `prev_*_points` um 1'000 senken, nicht unter 0 (eine Abfrage).
    2. `rollTo(now)` für alle Statistikzeilen in Blöcken (oder als Massenabfrage).
    3. `member_warnings.is_active` = false, wo `issued_at < now − 91 Tage`.
    4. `MemberStanding::refresh()` für alle zurückgeholten Mitglieder und Admins, in Blöcken von 200.

    Ausgabe: Zahl der neu berechneten Mitglieder.

- [ ] **Step 1: Failing tests schreiben**
  - `ForumPointsTest`:
    - `a reply earns the thread value` (Thema 75 → 75).
    - `a new thread earns the forum value`.
    - `deleting a post by its author or a moderator reverses exactly the booked amount` (Happy-Hour-Fall 100).
    - `a post booked with zero because of the limit costs nothing on delete`.
    - `deleting a legacy post deducts the thread value once`.
    - `deleting a thread reverses every post`.
    - `hiding, merging and anonymizing do not change points` (E3).
    - `a rolled back reply books nothing` (Exception im Create nach dem Event → keine Buchung).
  - `DailyVisitTest`:
    - `the first page view of a day books 5 points once`.
    - `a second view the same day books nothing`.
    - `guests and unverified members get nothing`.
    - `it does not count toward the daily limit`.
  - `PointsDailyCommandTest`:
    - `it melts previous periods by 1000 without going below zero`.
    - `it rolls week, month and year`.
    - `it expires warnings older than 91 days`.
    - `it refreshes claimed members and skips unclaimed legacy accounts`.
    - `it is scheduled daily at 00:05`.
- [ ] **Step 2: Tests laufen lassen, sie scheitern.** `timeout 300 ddev exec vendor/bin/pest tests/Feature/Points` → FAIL.
- [ ] **Step 3: Listener, Middleware und Befehl umsetzen.**
- [ ] **Step 4: Tests grün,** dazu `tests/Feature/Forum` (Abfragezählungen der Forenseiten dürfen durch die Middleware höchstens um eine Abfrage pro Tag und Mitglied steigen).
- [ ] **Step 5: Commit** `Punkte: Forenbeiträge, täglicher Besuch und Tageswartung`

### Task 4: Punkte im Profil, eigene Punkteübersicht und Rangliste

**Files:**
- Create:
  - `app/Http/Controllers/Site/LeaderboardController.php`, `resources/views/site/members/leaderboard.blade.php`
  - `app/Http/Controllers/Site/Account/PointsController.php`, `resources/views/site/account/points.blade.php`
  - `resources/views/site/members/partials/standing.blade.php`
- Modify: `routes/web.php`, `config/stvc.php` (Navigation), `resources/views/site/members/show.blade.php` (über `@push('member-profile.facts')`), `app/Models/Page.php` und `app/Routing/RedirectResolver.php` (Präfix `rangliste`, nur falls ausserhalb `/mitglieder`), `resources/css/app.css`
- Test: `tests/Feature/Points/LeaderboardTest.php`, `tests/Feature/Points/AccountPointsTest.php`, `tests/Browser/PointsPagesTest.php`

**Interfaces:**
- Produces:
  - Route `GET /mitglieder/rangliste` (`members.leaderboard`), registriert **vor** `members.show`.
    - Parameter `?zeitraum=` mit `gesamt` (Standard, nach `character_points`), `woche`, `monat`, `jahr` (nach `week_points`, `month_points`, `year_points` der laufenden Periode, nur Zeilen der aktuellen Periode und > 0).
    - Ohne Admins (Superuser) und ohne anonymisierte Konten. 50 pro Seite, Spalte „Platz“ über alle Seiten fortlaufend.
    - Jede Zeile zeigt Avatar, Name (Link nur, wenn `ProfilePresenter` einen erlaubt), Rang und Wert.
  - Route `GET /konto/punkte` (`account.points`), nur für `member`:
    - Oben Punkte, Charakterpunkte, Rang und der nächste Rang mit fehlenden Charakterpunkten.
    - Darunter die Aktivitätsquote mit den Teilen Woche, Monat, Jahr und Gesamt, „heute gesammelt X von 3'000“ und die Happy-Hour-Zeiten.
    - Unten die letzten Buchungen, 30 pro Seite, mit Grund, Betrag, Happy-Hour-Kennzeichen und Link zum Beitrag, wo vorhanden.
  - Profil-Fakten: Rang (bestehend), Charakterpunkte, Punkte. Bei nicht zurückgeholten Altkonten nur Rang (2a-Regel).
  - Community-Navigation: Eintrag `['label' => 'Rangliste', 'route' => 'members.leaderboard', 'auth' => false]` nach „Mitglieder“.
  - Das Benutzermenü bekommt den Eintrag „Meine Punkte“.

- [ ] **Step 1: Failing tests schreiben**
  - `LeaderboardTest`:
    - `it ranks by character points with continuous places across pages`.
    - `it excludes admins and anonymized accounts`.
    - `it lists weekly, monthly and yearly points of the current period only`.
    - `it does not link profiles that must stay closed`.
    - `it runs with a constant number of queries for 50 rows`.
  - `AccountPointsTest`:
    - `it shows the member's own bookings only`.
    - `it shows the points still missing to the next rank`.
    - `guests are redirected to login`.
  - `PointsPagesTest`: `assertAccessible` für `/mitglieder/rangliste`, `?zeitraum=woche` und `/konto/punkte`, hell, dunkel und 375 px ohne Überlauf.
- [ ] **Step 2: Tests laufen lassen, sie scheitern.**
- [ ] **Step 3: Controller, Ansichten und Navigation umsetzen.**
  - Die Rangliste ist eine Tafel wie die Forenliste. Die Plätze 1–3 haben ein Akzentkennzeichen.
  - Die Zeiträume sind Tabs als Links mit `aria-current`.
- [ ] **Step 4: Tests grün.** `timeout 600 ddev exec vendor/bin/pest tests/Feature/Points tests/Browser/PointsPagesTest.php`
- [ ] **Step 5: Commit** `Punkte: Rangliste, eigene Punkteübersicht und Anzeige im Profil`

### Task 5: Freundschaften

**Files:**
- Create:
  - Migration `database/migrations/2026_12_14_100100_create_friendships_table.php`
  - `app/Models/Friendship.php` mit Factory, `app/Community/Friends/FriendLevel.php`, `app/Community/Friends/Friendships.php`
  - `app/Livewire/Community/FriendshipButton.php` mit Ansicht
  - `app/Http/Controllers/Site/MemberFriendsController.php`, `resources/views/site/members/friends.blade.php`
  - `app/Livewire/Account/FriendRequests.php` mit Ansicht
- Modify: `app/Models/User.php` (`confirmedFriendsCount()` echt), `routes/web.php`, `config/stvc.php` (Navigation: Zähler offener Anfragen am Eintrag „Konto“ wie `subscriptions`), `resources/views/site/members/show.blade.php` (Abschnitt über `@push('member-profile.sections')`), `resources/css/app.css`
- Test: `tests/Feature/Community/FriendshipsTest.php`, `tests/Browser/FriendsPagesTest.php`

**Interfaces:**
- Produces:
  - **`friendships`:**
    - `id`, `user_id`, `friend_id` mit `user_id < friend_id` und unique (`user_id`, `friend_id`).
    - `level` tinyint 0–5 (0 = noch keine Freundschaft).
    - `pending_by_id` nullable (wer die offene Anfrage gestellt hat, Ziel ist die andere Seite).
    - `requested_at` nullable, `confirmed_at` nullable, `is_legacy`, timestamps.
  - `enum FriendLevel: int` 1–5 mit `label()` (Stufennamen aus der Bestandsaufnahme) und `color()` (weiss, gelb, grün, blau, rot als CSS-Klasse `friends-level-N`).
  - `Friendships`:
    - `request(User $from, User $to): Friendship` legt die Anfrage an (Stufe 0) bzw. bittet um Vertiefung (Stufe ≥ 1, < 5).
    - `accept(User $by, Friendship $f): void` setzt die Stufe +1 und `confirmed_at` bei der ersten Zustimmung.
    - `decline(User $by, Friendship $f): void` löscht bei Stufe 0, sonst bleibt die Stufe und `pending_by_id` wird null.
    - `cancel(User $by, Friendship $f): void` nimmt die eigene Anfrage zurück, gleiche Wirkung wie `decline`.
    - `end(User $by, Friendship $f): void` löscht die Freundschaft.
    - `between(User $a, User $b): ?Friendship`.
    - Regeln: Beide Seiten `isVerifiedMember()` und zurückgeholt, nicht dieselbe Person, höchstens eine offene Anfrage. Wer gefragt wurde, kann nicht selbst nochmals anfragen, sondern nur annehmen oder ablehnen. Verstösse werfen `ValidationException`.
    - Jede Änderung der bestätigten Anzahl ruft `MemberStanding::refresh()` für beide Seiten auf.
  - Route `GET /mitglieder/{nickname}/freunde` (`members.friends`), vor `members.show`. Liste der bestätigten Freunde mit Avatar, Stufenband und Stufenname, nach Stufe absteigend, 50 pro Seite. 404 für Profile, die nach 2a geschlossen sind.
  - Profilabschnitt „Freunde“: Anzahl, die 8 engsten mit Avatar und Link „Alle Freunde“. Dazu der Knopf `FriendshipButton` mit den Zuständen Anfragen, Anfrage gestellt (zurücknehmen), Annehmen/Ablehnen, Freundschaft vertiefen, Vertiefung angefragt und Beenden (mit Bestätigung).
  - Route `GET /konto/freunde` (`account.friends`): erhaltene und gestellte Anfragen mit Annehmen, Ablehnen und Zurücknehmen.
  - `User::pendingFriendRequestsCount(): int` liefert die Zahl der Anfragen, die auf dieses Mitglied warten; sie erscheint als Zähler in der Navigation.

- [ ] **Step 1: Failing tests schreiben** (`FriendshipsTest`)
  - `a request and its acceptance create level 1 and count for both`.
  - `deepening asks the other side and raises one level up to 5`.
  - `declining a deepening keeps the level`.
  - `declining a first request removes it`.
  - `ending removes the friendship and refreshes both standings`.
  - `it rejects requests to oneself, unclaimed, anonymized or unverified members and duplicates`.
  - `a requested member cannot request back but can accept`.
  - `only the two members can act on their friendship` (Fremde bekommen 403/Validierungsfehler).
  - `the friends page lists confirmed friends by level and hides closed profiles`.
  - `the nav shows the number of waiting requests`.
- [ ] **Step 2: Tests laufen lassen, sie scheitern.**
- [ ] **Step 3: Modell, Dienst, Livewire-Komponenten und Seiten umsetzen.** Stufenbänder als kleine Farbbalken mit Textlabel. Die Farbe allein trägt keine Information.
- [ ] **Step 4: Tests grün,** dazu `FriendsPagesTest` (`assertAccessible` für Freundesliste, Profil mit Knopf und `/konto/freunde`; Ablauf Anfragen und Annehmen im Browser, mobil).
- [ ] **Step 5: Commit** `Community: Freundschaften mit Stufen`

### Task 6: Bewertungen

**Files:**
- Create:
  - Migration `database/migrations/2026_12_14_100200_create_member_ratings_table.php`
  - `app/Models/MemberRating.php` mit Factory, `app/Community/Ratings/RatingScale.php`
  - `app/Livewire/Community/RateMember.php` mit Ansicht, `resources/views/site/members/partials/ratings.blade.php`
- Modify: `app/Models/User.php` (`ratingAverage()` echt, `ratingsCount()`), `resources/views/site/members/show.blade.php` (Abschnitt), `resources/css/app.css`
- Test: `tests/Feature/Community/RatingsTest.php`, `tests/Browser/RatingsTest.php`

**Interfaces:**
- Produces:
  - **`member_ratings`:** `id`, `rated_id`, `rater_id` nullable (null nur bei Altdaten ohne Konto), `rater_name` nullable, `score` tinyint 1–10, `opinion` text, `is_legacy`, timestamps. Unique (`rated_id`, `rater_id`).
  - `RatingScale::label(int $score): string` (Stufennamen 1–10 aus der Bestandsaufnahme), `RatingScale::MIN = 1`, `MAX = 10`, `OPINION_MAX = 1000`.
  - `User::ratingAverage(): ?float` (Durchschnitt aller Bewertungen, null ohne) und `User::ratingsCount(): int`. Beide werden pro Anfrage einmal geladen (`withAvg`/`withCount` im Profil-Controller), damit keine Abfrage pro Aufruf entsteht.
  - `RateMember` (Livewire im Profil, nur für bestätigte, zurückgeholte Mitglieder):
    - Formular mit Auswahl 1–10 samt Namen und Meinung (Pflicht, ≤ 1'000 Zeichen). Gibt es schon eine Bewertung, wird sie vorausgefüllt und geändert (E7).
    - Ziel nicht man selbst, nicht Admin, nicht nicht zurückgeholt.
    - Rate-Limit 10 Änderungen pro Stunde.
    - Danach `MemberStanding::refresh($rated)`.
  - Profilabschnitt „Bewertung“:
    - Kopf mit gerundetem Durchschnitt (`round()`), Stufenname und „N Meinungen“; ohne Bewertungen „Noch keine Meinungen“.
    - Darunter die Meinungen, 10 pro Seite (`?meinungen=`), neueste zuerst, mit Avatar, Name, Wert und Datum.
    - Admins können eine Meinung löschen (Bestätigung, Protokoll über activitylog).

- [ ] **Step 1: Failing tests schreiben** (`RatingsTest`)
  - `a member rates another with score and opinion`.
  - `rating again changes the existing rating`.
  - `it rejects self, admin, unclaimed targets, scores outside 1–10 and empty or overlong opinions`.
  - `the profile shows the rounded average with its label and paginated opinions`.
  - `the rating changes the character points of the rated member`.
  - `an admin deletes an opinion with a log entry`.
  - `opinions are escaped`.
- [ ] **Step 2: Tests laufen lassen, sie scheitern.**
- [ ] **Step 3: Umsetzen.**
- [ ] **Step 4: Tests grün,** dazu der Browser-Test: `assertAccessible` fürs Profil mit Bewertungen und Formular, hell, dunkel und 375 px.
- [ ] **Step 5: Commit** `Community: Bewertungen von Mitgliedern`

### Task 7: Umfragen – Modell und Forenumfragen

**Files:**
- Create:
  - Migration `database/migrations/2026_12_14_100300_create_polls_tables.php`
  - `app/Models/Poll.php`, `PollOption.php`, `PollVote.php`, `PollComment.php` mit Factories
  - `app/Community/Polls/CastVote.php`, `app/Community/Polls/PollRules.php`
  - `app/Livewire/Community/PollBox.php` mit Ansicht
- Modify: `app/Livewire/Forum/NewThread.php` und Ansicht (Umfrage-Abschnitt, wenn `polls_allowed`), `app/Forum/Actions/CreateThread.php` (Umfrage in derselben Transaktion), `resources/views/site/forum/thread.blade.php` (PollBox im Themenkopf), `resources/views/site/forum/partials/thread-row.blade.php` (Kennzeichen „Umfrage“), `resources/css/app.css`
- Test: `tests/Feature/Community/ForumPollsTest.php`, `tests/Browser/ForumPollsTest.php`

**Interfaces:**
- Produces:
  - **`polls`:**
    - `id`, `thread_id` nullable unique (Forenumfrage), `user_id` nullable, `author_name` nullable.
    - `title` string(255), `voters_public` bool, `closes_at` nullable (Forenumfrage: Erstellung + 7 Tage).
    - `votes_count` unsigned int, `is_legacy`, timestamps, soft deletes.
    - Index (`user_id`, `thread_id`, `created_at`).
  - **`poll_options`:** `id`, `poll_id`, `label` string(255), `position` smallint, `votes_count` unsigned int, `needs_majority` bool.
  - **`poll_votes`:** `id`, `poll_id`, `option_id`, `user_id` nullable, `voter_name` nullable, `created_at`. Unique (`poll_id`, `user_id`).
  - **`poll_comments`:** `id`, `poll_id`, `user_id` nullable, `author_name` nullable, `body` text, `is_legacy`, timestamps, soft deletes.
  - `Poll` nutzt `HasForumAuthor` (`authorLabel()`, `authorProfileUrl()`) wie Beiträge und Themen. `Poll::isOpen(): bool`:
    - Forenumfrage: `closes_at` in der Zukunft und das Thema nicht geschlossen.
    - Community-Umfrage: Sie ist die neueste Umfrage ihres Autors (Task 8).
  - `CastVote::handle(User $user, Poll $poll, PollOption $option): PollVote`:
    - Prüft: bestätigtes Mitglied, `isOpen()`, nicht der eigene Autor, Option gehört zur Umfrage, noch keine Stimme.
    - Zählt hoch, in einer Transaktion mit `lockForUpdate` auf die Umfrage.
    - Bucht `Points::award(..., PollVote, 5, $vote)` (E8).
  - `PollRules::OPTIONS_FORUM = [2, 10]`, `OPTIONS_COMMUNITY = [2, 20]`, `FORUM_DURATION_DAYS = 7`, `COMMUNITY_INTERVAL_DAYS = 7`.
  - `PollBox` (Livewire), gleich für Forum und Community:
    - Optionen als Radiogruppe mit „Abstimmen“.
    - Nach der Stimme, nach dem Ende oder über „Ergebnis anzeigen“: Balken mit Prozent (Stimmen der Option / alle Stimmen, E9), Stimmenzahl und markierte eigene Wahl.
    - Bei `needs_majority` der Hinweis „Absolute Mehrheit nötig“.
    - Endet die Umfrage, steht dort „Endet am …“ bzw. „Beendet“.
    - Bei `voters_public` eine aufklappbare Liste der Abstimmenden.
  - `NewThread`: In Foren mit `polls_allowed` gibt es den aufklappbaren Abschnitt „Umfrage hinzufügen“ mit Frage und 2–10 Optionen (Felder hinzufügen und entfernen). Bei genau 2 Optionen kommt die Auswahl „Absolute Mehrheit nötig für …“ dazu.

- [ ] **Step 1: Failing tests schreiben** (`ForumPollsTest`)
  - `a thread with a poll can be started only in forums that allow polls`.
  - `it requires 2 to 10 distinct non-empty options`.
  - `a member votes once and earns 5 points`.
  - `it rejects votes after 7 days, in closed threads, by the author, twice or for a foreign option` (keine Buchung).
  - `results are visible after voting, after closing and on request`.
  - `percentages refer to the votes cast`.
  - `the voter list appears only when voters are public`.
  - `the thread list marks threads with a poll`.
  - `poll texts are escaped`.
- [ ] **Step 2: Tests laufen lassen, sie scheitern.**
- [ ] **Step 3: Umsetzen.** Die Balken bekommen Text (Prozent und Zahl); sie sind kein reines Farbsignal.
- [ ] **Step 4: Tests grün,** dazu der Browser-Test: Thema mit Umfrage anlegen, abstimmen, Ergebnis sehen; `assertAccessible` hell, dunkel und mobil.
- [ ] **Step 5: Commit** `Umfragen: Datenmodell und Umfragen in Forenthemen`

### Task 8: Community-Umfragen mit Kommentaren

**Files:**
- Create:
  - `app/Http/Controllers/Site/PollController.php`, Ansichten `resources/views/site/polls/index.blade.php`, `show.blade.php`, `archive.blade.php`
  - `app/Livewire/Community/PollEditor.php` mit Ansicht, `app/Livewire/Community/PollComments.php` mit Ansicht
  - `app/Policies/PollPolicy.php`, `app/Policies/PollCommentPolicy.php`
- Modify: `routes/web.php`, `config/stvc.php` (Navigation „Umfragen“), `app/Models/Page.php`, `app/Routing/RedirectResolver.php` (Präfix `umfragen`), `resources/views/site/members/show.blade.php` (Hinweis auf die aktuelle Umfrage), Sitemap (nur `/umfragen` und offene Umfragen)
- Test: `tests/Feature/Community/CommunityPollsTest.php`, `tests/Browser/CommunityPollsTest.php`

**Interfaces:**
- Produces:
  - `GET /umfragen` (`polls.index`): aktuelle Umfragen, also je Mitglied die neueste ohne `thread_id`, neueste zuerst, 20 pro Seite. Jede Zeile zeigt Titel, Autor mit Avatar, Stimmen, Kommentare und Datum. Oben steht der Knopf „Neue Umfrage“ (wenn erlaubt), sonst „Deine nächste Umfrage ab …“.
  - `GET /umfragen/{poll}` (`polls.show`): `PollBox` und darunter die Kommentare. Eine nicht mehr aktuelle Umfrage zeigt das Ergebnis und den Hinweis „Archiviert“, ohne Abstimmen und Kommentieren. Forenumfragen leiten per 301 auf ihr Thema.
  - `GET /mitglieder/{nickname}/umfragen` (`members.polls`): Archiv eines Mitglieds, vor `members.show`.
  - `GET /umfragen/neu` und `GET /umfragen/{poll}/bearbeiten` → `PollEditor`.
    - Titel, 2–20 Optionen, „Abstimmende öffentlich zeigen“.
    - Anlegen höchstens eine pro 7 Tage (`PollPolicy::create`).
    - Bearbeiten und Löschen durch den Autor nur ohne Stimmen; Admins und globale Moderatoren dürfen immer löschen (soft delete, Protokoll).
  - `PollComments`: Kommentare (Klartext, ≤ 1'000 Zeichen, Rate-Limit 10 pro 10 Minuten) nur bei aktuellen Umfragen, 20 pro Seite, älteste zuerst. Löschen durch Autor, Admins und globale Moderatoren.
  - Profil: Hat das Mitglied eine aktuelle Umfrage, verlinkt der Abschnitt „Umfrage“ sie, dazu „Alle Umfragen“.

- [ ] **Step 1: Failing tests schreiben** (`CommunityPollsTest`)
  - `the index lists only the latest poll of each member`.
  - `a member creates a poll with 2 to 20 options at most once per 7 days`.
  - `the author edits or deletes only while nobody has voted`.
  - `an older poll is archived: results visible, no voting, no comments`.
  - `voting earns 5 points once`.
  - `comments are escaped, limited and deletable by author and moderators only`.
  - `forum polls redirect to their thread`.
  - `polls of unclaimed or anonymized members are not listed`.
  - `the sitemap lists current polls only` (keine archivierten, keine gelöschten).
- [ ] **Step 2: Tests laufen lassen, sie scheitern.**
- [ ] **Step 3: Umsetzen.**
- [ ] **Step 4: Tests grün,** dazu der Browser-Test: `assertAccessible` für `/umfragen`, eine Umfrage mit Kommentaren, Editor und Archiv, hell, dunkel und mobil.
- [ ] **Step 5: Commit** `Umfragen: Community-Umfragen mit Kommentaren und Archiv`

### Task 9: Import von Freunden, Bewertungen, Statistik und Umfragen

**Files:**
- Create:
  - `app/Import/Importers/FriendshipImporter.php`, `RatingImporter.php`, `PointStatisticImporter.php`, `PollImporter.php`
  - Fixtures `tests/Fixtures/Legacy/stvcumfragen.sql` (erfundene Zeilen) und Ergänzungen der bestehenden Community-Fixture um `freunde`, `bewertungen`, `punktestatistiken` (erfundene Zeilen)
- Modify: `app/Import/ImporterRegistry.php` (Keys `friendships`, `ratings`, `point_statistics`, `polls` nach `warnings`), `config/database.php` (Verbindung `legacy_polls`), `.env.example`, Test-Bootstrap für das Präfix der Fixture
- Test: `tests/Feature/Import/CommunityImportTest.php`, `tests/Feature/Import/PollImportTest.php`

**Interfaces:**
- Consumes: `LegacyNickname::resolve()`, `LegacyForumText::decode()`, `Importer::upsertByLegacy()`, `warnUnresolvedNicknames()`.
- Produces:
  - **`friendships`** (Quelle `stvc.freunde`):
    - Paare werden über beide Richtungen zusammengeführt. Die Stufe ist die höhere `stufe` mit `zustimmung=1`.
    - Offene Anfrage: Gibt es eine Zeile mit `zustimmung=0`, wird `pending_by_id` deren `nickname`. Bei Stufe 0 ohne bestätigte Gegenrichtung ist es eine offene Erstanfrage.
    - `legacy_ids` je Paar (Schlüssel „kleinere Alt-ID der beiden Zeilen“).
    - Paare mit einem nicht zuordenbaren Nickname werden übersprungen und gezählt.
  - **`member_ratings`** (Quelle `stvc.bewertungen`):
    - `rated` muss zuordenbar sein. Ist der `autor` nicht zuordenbar, bleibt die Bewertung mit `rater_name` (wie der Gastname im Forum).
    - Punkte ausserhalb 1–10 werden begrenzt und gewarnt. `opinion` wird dekodiert.
    - Doppelte Paare: Die neueste Bewertung gewinnt, die übrigen werden übersprungen.
  - **`point_statistics`** (Quelle `stvc.punktestatistiken`): Felder 1:1, Perioden aus `kalenderwoche`/`monat`/`jahr` zum Stand des Exports. Der Tagesjob schaltet danach weiter.
  - **`polls`** (Quellen `stvcumfragen.umfragen`, `optionen`, `abstimmungen`, `kommentare`):
    - Alt-ID als Schlüssel über `legacy_ids`. `thread_id` nur, wenn das Thema existiert; sonst wird die Umfrage als Community-Umfrage geführt und gewarnt.
    - Forenumfragen: `closes_at` = Erstellung + 7 Tage (alle abgelaufen).
    - Stimmen und Kommentare: Nicht zuordenbare Nicknames werden als `voter_name` bzw. `author_name` übernommen. Zähler werden aus den importierten Stimmen neu gezählt, nicht aus `zustimmungen`.
    - `offenlegung` wird zu `voters_public`.
    - Was lokal geändert wurde (soft-gelöscht), überschreibt der Import nicht.
    - Themen mit `umfrageoptionen` > 0 ohne Umfragezeile (rund 58) bekommen keine Umfrage; sie werden gezählt und im Bericht genannt (nur IDs).
  - Nach dem Import keine Punktebuchungen für Altstimmen und keine Neuberechnung (das macht Task 10).

- [ ] **Step 1: Failing tests schreiben** (mit erfundenen Fixture-Zeilen)
  - `it merges both directions of a friendship into one pair with the confirmed level`.
  - `it keeps an open deepening request and an open first request`.
  - `it imports ratings, keeps unresolved raters as names and the latest of duplicates`.
  - `it imports point statistics`.
  - `it imports community and forum polls with options, votes and comments and recounts the counters`.
  - `it decodes urlencoded latin1 texts`.
  - `a second run changes nothing` (Zählung `UpsertStatus::Unchanged`).
  - `a soft-deleted poll is not restored`.
- [ ] **Step 2: Tests laufen lassen, sie scheitern.**
- [ ] **Step 3: Importer umsetzen.**
- [ ] **Step 4: Tests grün.** `timeout 600 ddev exec vendor/bin/pest tests/Feature/Import`
- [ ] **Step 5: Commit** `Import: Freunde, Bewertungen, Punktestatistik und Umfragen`

### Task 10: Startstand berechnen und gegen die Altwerte prüfen

**Files:**
- Create: `app/Console/Commands/PointsRecalculateCommand.php`
- Test: `tests/Feature/Points/PointsRecalculateCommandTest.php`

**Interfaces:**
- Produces: `stvc:points-recalculate {--dry-run} {--report=storage/app/points-report.csv}`.
  - Rechnet für **alle** Mitglieder (auch nicht zurückgeholte) Aktivitätsquote und Charakterpunkte mit der Formel, so wie das Altsystem sie beim letzten Besuch berechnet hätte. Als `now` dient der Zeitpunkt des letzten Logins (`last_login_at`), damit Aktivitätsquote und Verwarnungsfenster zum Altstand passen.
  - Ausgabe:
    - Anzahl gleich, Anzahl mit Abweichung ≤ 1 % und > 1 %, die grössten 20 Abweichungen als Alt-ID mit Differenz, ohne Nickname.
    - Die CSV in `storage/` (nicht im Repo) enthält `legacy_id`, alt, neu und Differenz.
  - Ohne `--dry-run` werden `character_points`/`rank` nur für zurückgeholte Konten gespeichert (E6). Nicht zurückgeholte behalten `legacy_character_points` als `character_points` und `legacy_rank` als `rank`, beides wird hier einmalig kopiert.

- [ ] **Step 1: Failing tests schreiben**
  - `it reports matches and deviations without nicknames`.
  - `it copies legacy values for unclaimed accounts and recalculates claimed ones`.
  - `dry run changes nothing`.
- [ ] **Step 2: Tests laufen lassen, sie scheitern.**
- [ ] **Step 3: Befehl umsetzen.**
- [ ] **Step 4: Tests grün.**
- [ ] **Step 5: Commit** `Punkte: Startstand berechnen und mit den Altwerten vergleichen`

### Task 11: Backend und Kontolöschung

**Files:**
- Create:
  - `app/Filament/Resources/Members/RelationManagers/PointTransactionsRelationManager.php`
  - `app/Members/Listeners/RemoveCommunityTies.php`
- Modify: `app/Filament/Resources/Members/MemberActions.php` (Aktionen „Punkte korrigieren“ und „Bonuspunkte vergeben“), `app/Filament/Resources/Members/MemberResource.php` (Relation Manager), `app/Filament/Resources/Members/Schemas/MemberForm.php` (Punktestand nur lesend), `app/Providers/AppServiceProvider.php`
- Test: `tests/Feature/Filament/MemberPointsTest.php`, `tests/Feature/Members/AnonymizeCommunityTest.php`

**Interfaces:**
- Produces:
  - Aktion „Punkte korrigieren“ (nur Admins): Betrag (±, ≠ 0, Betrag ≤ 100'000), Grund (Pflicht, ≤ 255). Ruft `Points::adjust(..., Adjustment, ...)` auf und schreibt ins activitylog.
  - Aktion „Bonuspunkte vergeben“: Anzahl (±, ≠ 0), Grund (Pflicht). Ändert `bonus_points`, schreibt eine `Bonus`-Buchung mit Betrag 0 und Notiz (Protokoll) und ruft `MemberStanding::refresh()` auf.
  - Relation Manager „Punktebuchungen“: nur lesend, neueste zuerst, mit Grund, Betrag, Happy Hour, Bezug, Von und Notiz.
  - `RemoveCommunityTies` auf `MemberAnonymized` (2a), innerhalb der Transaktion:
    - Freundschaften des Mitglieds löschen und abgegebene Bewertungen löschen; Stand der Betroffenen neu berechnen.
    - Erhaltene Bewertungen löschen.
    - Umfragen bleiben mit „Ehemaliges Mitglied“ (`HasForumAuthor`), Kommentare werden gelöscht, Stimmen bleiben anonym (`user_id` null).
    - Punktebuchungen bleiben für die Statistik, das Konto fällt aus der Rangliste (Task 4).

- [ ] **Step 1: Failing tests schreiben**
  - `MemberPointsTest`:
    - `an admin corrects points with a reason and a log entry`.
    - `an admin grants bonus points which raise the character points`.
    - `editors without admin role cannot use the actions`.
    - `the relation manager lists bookings`.
  - `AnonymizeCommunityTest`:
    - `deleting an account removes friendships and ratings and refreshes the others`.
    - `its polls stay under the placeholder and its votes stay counted`.
- [ ] **Step 2: Tests laufen lassen, sie scheitern.**
- [ ] **Step 3: Umsetzen.**
- [ ] **Step 4: Tests grün.**
- [ ] **Step 5: Commit** `Punkte: Korrektur und Bonuspunkte im Backend, Aufräumen beim Löschen eines Kontos`

### Task 12: Abnahme mit echten Daten und Übergabe

**Files:**
- Create: `docs/superpowers/notes/2026-12-14-phase2c-uebergaben.md`
- Modify: `README.md` (Importschritte 2c, Scheduler), ggf. `.ddev`-Befehle für die Umfragen-Datenbank

- [ ] **Step 1: Altdaten laden.**
  - `ddev import-db --database=legacy_stvcumfragen --file=DATEN/legacy/mysql/stvcumfragen.sql`
  - `legacy_stvc` ist aus 2a vorhanden, sonst neu laden.
  - Danach `ddev exec php artisan migrate --force`.
- [ ] **Step 2: Import.**
  - `timeout 1800 ddev exec php artisan stvc:import friendships ratings point_statistics polls`
  - Danach ein zweiter Lauf: Er ändert nichts.
- [ ] **Step 3: Startstand.**
  - `ddev exec php artisan stvc:points-recalculate --dry-run`: Zahlen und grösste Abweichungen prüfen. Abweichungen erklären, z. B. mit Zählerfehlern im Altsystem (`users.freunde` ohne Anpassung beim Löschen) oder mit Bewertungen gelöschter Mitglieder.
  - Dann ohne `--dry-run`.
  - Danach `stvc:points-daily` einmal laufen lassen.
- [ ] **Step 4: Sichtprüfung** mit Screenshots, hell, dunkel und 375 px:
  - Rangliste und Profil mit Freunden, Bewertung und Umfrage.
  - `/konto/punkte`, `/konto/freunde`, `/umfragen`, ein Forenthema mit Altumfrage.
- [ ] **Step 5: Übergabenotiz.**
  - Inhalt: Kennzahlen des Imports ohne Namen, die Entscheidungen E1–E11 und die Schnittstellen für 2d.
  - 2d bucht `Points::award(..., ArticleComment, 30, $comment)` beim Kommentieren und `Points::reverse()` beim Löschen.
  - Dazu die offenen Punkte.
- [ ] **Step 6: `timeout 1500 ddev composer check` grün, Commit** `Übergabe 2c: Abnahme mit echten Daten und offene Punkte`
