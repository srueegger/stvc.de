# Phase 2 – Mitglieder und Community: Design

Stand: 2026-12-12. Baut auf dem Phase-1-Spec auf (`2026-12-01-stvc-relaunch-phase1-design.md`) und ersetzt dort die Punkte, die hier anders entschieden sind (siehe „Änderungen gegenüber dem Phase-1-Spec“).

## Absicht

Auf stvc.de soll wieder geschrieben und diskutiert werden, nicht nur gelesen. Die Community richtet sich an **alte und neue Mitglieder gleichermassen**:

- Alte Mitglieder holen ihr Konto einfach zurück und finden ihre Geschichte wieder: Forenbeiträge, Rang, Gästebuch und Nachrichten.
- Neue Fans finden einen einladenden Einstieg.

Der **Livegang kommt erst, wenn Phase 2–4 gebaut sind** (Entscheid vom 2026-12-12). Phase 2 wird vollständig gebaut und lokal mit den echten Altdaten abgenommen, ist aber noch nicht öffentlich.

## Ausgangslage (Bestandsaufnahme der Altdaten, Stand Backup 2026-11-30)

- **Mitglieder:** 1'947 in `stvc.users` (66 Spalten), davon 1'946 mit E-Mail-Adresse. Logins seit 2020: etwa 45, seit 2010: etwa 480. Passwörter sind fast alle DES-crypt-Hashes und nicht übernehmbar.
- **Rollen:** Es gibt Rollenfelder für Administration, Forums-, Chat- und TrekBay-Moderation. Gelöschte Mitglieder stehen in `users_geloescht` (92), Verwarnungen in `users_delikte` (94, Stufen 1–5).
- **Forum** (`stvcforum`):
  - 9 Kategorien, 45 Foren (ohne Unterforen), 2'887 Themen, 383'061 Beiträge aus 2005–2019.
  - Autoren stehen als **Nickname-Text** in den Beiträgen, nicht als ID. 49 von 376 Themenautoren existieren nicht mehr als Mitglied.
  - Abos und Favoriten stehen in `status` (2'187).
  - Themenfelder: aktiv (offen, geschlossen, Sonderwert 2), wichtig (angepinnt), Punkte pro Beitrag, Aufrufe.
  - Forenfelder: Moderatoren (Nicknames als Text), exklusiv, spezial (event, schiffsrat, moderation, administration), Umfragen erlaubt.
- **Altformatierung der Beiträge:**
  - Die Texte sind latin1, URL-kodiert und HTML-escaped.
  - Pseudo-Tags: `<fett>`, `<kursiv>`, `<unterstrichen>`, `<zitat>`, `<bild>`, `<linie>`, `<br />`, `<url name="…">`, `<email name="…">`. Dazu kommen das jüngere Format `{f}…{.f}`, Smiley-Kürzel (15 Grafiken in `community/graphics/smileys`) und vereinzelt echtes HTML.
  - Es gibt keine Dateianhänge.
  - Referenzcode: `community/funktionen/formatierungscodes.php` und `forum/includes/`.
- **Gästebuch:** `guestbooks` mit 49'478 Einträgen, davon 37'058 privat. Es war der eigentliche Kanal für private Nachrichten.
- **Messenger:** `messenger` mit 94'971 Einträgen, davon rund 89'600 automatische Punkte- und Systemmeldungen. Echte Nachrichten zwischen Mitgliedern sind es höchstens wenige Tausend, die genaue Zahl ermittelt der Import.
- **Punkte und Ränge:**
  - Spalten in `users`: punkte, familiepunkte, bonuspunkte, charakterpunkte, rang, aktivitaetsquote, punktebegrenzung.
  - Die Logik steht in `community/punktesystem.php`, `bruecke.php`, `schiffsregeln.php` und `includes/aktivitaetsquote.php`.
  - Statistik pro Woche, Monat und Jahr in `punktestatistiken`.
- **Freunde** `freunde` (10'039, Stufen 0–5, Zustimmung), **Bewertungen** `bewertungen` (2'241, Punkte 1–10, Stufennamen in `bewertungen_bezeichnungen`).
- **Umfragen:**
  - `stvcumfragen`: 1'068 Umfragen, 32'589 Stimmen, rund 13'000 Optionen, 3'620 Kommentare.
  - Die Verknüpfung zu Forenthemen läuft über `umfragen.forum_thema_id`.
  - Zusätzlich gibt es Umfrageoptionen direkt an 100 Forenthemen.
- **Artikelkommentare:**
  - `stvcwebsite.artikelkommentare` hat 2'819 Einträge, davon rund 400 echte (der Rest ist Spam von 2016) und rund 240 von angemeldeten Mitgliedern.
  - Sie wurden in Phase 1b schon als `comments` importiert und sind unsichtbar. Der Autor steht als Nickname mit `angemeldet`-Flag, nicht als ID.
- **Avatare:** 464 Dateien in `community/graphics/usergraphics/`, benannt nach Nickname. **Awards:** 56 Grafiken, das Feld `awards` am Mitglied.

## Ziele

1. Registrierung neuer Mitglieder, Login, Passwort vergessen, Konto zurückholen für Altmitglieder.
2. Profile mit übernommenen Altdaten und Sichtbarkeitseinstellungen.
3. Das Forum mit der übernommenen Struktur. Alte Themen laufen normal weiter.
4. Moderation im Frontend: Beiträge bearbeiten, ausblenden, löschen und zusammenfügen; Themen schliessen, anpinnen, verschieben, umbenennen und zusammenfügen; gemeldete Beiträge abarbeiten; Verwarnungen.
5. Forenstruktur im Backend pflegbar: Kategorien, Foren, Reihenfolge, Beschreibungen, Moderatoren, Punkte pro Beitrag, Umfragen erlaubt, Zugriffsbeschränkung.
6. Altbeiträge sehen aus wie früher. Neue Beiträge entstehen in Filaments Editor mit einem strikten HTML-Filter auf dem Server.
7. Punkte und Ränge nach dem **alten System**, mit Freunden, Bewertungen und Verwarnungen als Eingaben der Formel.
8. Umfragen in Forenthemen und Community-Umfragen.
9. Private Nachrichten (übernommen und neu) und Gästebuch (übernommen und neu).
10. Artikelkommentare anzeigen und schreiben.
11. Alle Seiten responsiv (ab 375 px voll bedienbar), Hell- und Dunkelmodus, WCAG 2.1 AA wie in Phase 1.

## Nicht-Ziele (Phase 2)

- **Livegang.** Ebenso die Einladungs-Mail an alle Altmitglieder: Sie wird gebaut, aber erst später manuell ausgelöst (siehe Mitglieder).
- **Phase 3 und 4:** Chat, Brücke, Quartiere, Familien (inkl. Familienforen und Familienpunkte), Privatlogs/Tagebuch, Termine, TrekBay, TrekCards, Lotto, Schiffsrat, Replikatoren, Holodeck, Flashspiele, Padd-Homepages.
- Medienkommentare: Sie haben keinen Mitgliederbezug, es sind eher Bildtexte.
- Automatische Punkte- und Systemmeldungen des alten Messengers.
- Grösse, Gewicht, BMI, IP-Adressen, alte Passwort-Hashes.

## Anti-Ziele

- Ein Forum, in dem Altbeiträge kaputt, unformatiert oder mit Entity-Salat erscheinen.
- Private Inhalte (private Gästebucheinträge, Nachrichten, E-Mail) werden für Dritte sichtbar, auch nicht durch Suche, Sitemap, Feeds oder Profilvorschauen.
- HTML-Eingaben, über die sich Skripte, Styles oder fremde Einbettungen einschleusen lassen.
- Moderation, die nur im Backend geht und deshalb im Alltag nicht genutzt wird.
- Eine mobile Ansicht als Nebensache.

## Änderungen gegenüber dem Phase-1-Spec

- **Gästebuch und private Nachrichten werden übernommen.** Der Phase-1-Spec schloss sie aus.
- **E-Mail, Geburtsdatum und Wohnort werden übernommen.** Grösse, Gewicht, BMI und IP weiterhin nicht.
- **Die schreibgeschützte Altseite unter alt.stvc.de entfällt voraussichtlich**, weil vor dem Livegang alles nachgebaut ist. Alte Community-URLs zeigen beim Livegang direkt auf die neuen Seiten. Bis dahin leiten sie auf die Startseite (`config/stvc.php`, `legacy_folders`). Die Altseite läuft bis zum Livegang normal weiter. Deshalb braucht es **vor dem Livegang einen frischen Export der Altdaten**, und alle Importe müssen wiederholbar sein, also idempotent über `legacy_ids`.

## Entscheidungen des Auftraggebers

- Alte und neue Mitglieder sind gleich wichtig.
- Nachrichten und Gästebuch werden übernommen. E-Mail, Geburtsdatum und Wohnort werden übernommen, Gewicht und BMI nicht.
- Alte Themen laufen normal weiter. Die Forenstruktur wird vorerst übernommen und ist im Backend konfigurierbar.
- Es gibt ein **Moderationsinterface im Frontend**, inklusive Zusammenfügen von Beiträgen und von Themen.
- Die Altformatierung wird für alte Beiträge übernommen. Neue Beiträge entstehen mit **Filaments RichEditor** und einem Sicherheitsfilter.
- Das **Layout des jetzigen STVC-Community-Bereichs** wird übernommen und ins neue Design überführt. Hell- und Dunkelmodus und **responsiv** sind wichtig.
- **Punkte und Ränge nach dem alten System.**
- Umfang Phase 2 wie in den Zielen. Alles andere kommt in Phase 3 und 4.
- Vorgehen A: alles selbst bauen in der bestehenden Laravel-/Filament-Anwendung, kein Forenpaket und keine Fremdsoftware.
- **Erst bauen, die E-Mail an alle Altmitglieder geht erst später raus.**

## Vorgehensweisen

- **A) Selbst bauen in der bestehenden App (gewählt).** Forum, Profile, Nachrichten und Punkte sind eigene Domänen in Laravel, mit Filament fürs Backend und Livewire und Blade fürs Frontend wie in Phase 1. Das ist mehr Arbeit, passt aber genau zu Moderation, Altformat, Punkteformel und Design, mit einem Login und einem Backend.
- B) Ein Laravel-Forenpaket als Basis, etwa `teamteatime/laravel-forum`. Es spart Grundfunktionen, aber Frontend-Moderation mit Zusammenfügen, Altformat, Umfragen, Punkte pro Forum und das Design müssten gegen das Paket gebaut werden. Das ergibt zwei Denkweisen im Code und eine fremde Abhängigkeit.
- C) Fremde Forensoftware (Discourse, Flarum) ist schon im Phase-1-Spec ausgeschlossen.

## Aufteilung in Pläne

Die vier Pläne werden nacheinander gebaut, jeder mit eigenem Branch und PR, getestet und gemergt. Die Reihenfolge folgt den Abhängigkeiten.

- **2a Mitglieder:** Registrierung, Login, Konto zurückholen, Profile und Sichtbarkeit, Rollen, Import der Mitglieder und Avatare, Mitgliederverwaltung im Backend, Grundgerüst des Community-Layouts.
- **2b Forum:** Struktur und Backend, Themen und Beiträge, Editor mit Filter, Import mit Formatumwandlung, Frontend-Moderation, Melden, Abos und Benachrichtigungen, Forensuche, Weiterleitungen der alten Forum-URLs.
- **2c Punkte und Ränge:** alte Formel, Punkte pro Aktion, Freunde, Bewertungen, Verwarnungen, Umfragen (Forum und Community), Ranglisten bzw. Statistik.
- **2d Persönliches:** private Nachrichten, Gästebuch, Artikelkommentare.

## Inhalt im Einzelnen

### Mitglieder (2a)

- **Benutzermodell:** dasselbe `User` wie für das Redaktionsteam aus Phase 1. Die Rollen laufen über spatie/permission:
  - Mitglied, Moderator (global oder je Forum), Administrator.
  - Dazu die bestehenden Redaktionsrollen.
  - Der Backend-Zugang bleibt Team und Admins vorbehalten.
- **Registrierung:**
  - Felder: Nickname, E-Mail, Passwort.
  - Bestätigung per E-Mail-Link.
  - Spamschutz ohne Drittanbieter: Honeypot-Feld, Mindestausfüllzeit, Rate-Limit pro IP. Die IP wird nur flüchtig für das Rate-Limit genutzt, nicht gespeichert.
  - Kein externes Captcha.
  - Nicknames sind eindeutig, ohne Unterschied zwischen Gross- und Kleinschreibung. Alte Nicknames bleiben für ihre Altmitglieder reserviert, auch wenn das Konto noch nicht zurückgeholt ist.
- **Konto zurückholen:**
  - Altkonten sind importiert, aber ohne nutzbares Passwort. Status „nicht zurückgeholt“.
  - „Passwort vergessen“ bzw. „Konto zurückholen“ mit Nickname oder E-Mail schickt einen Link an die hinterlegte Adresse. Nach dem Setzen des Passworts ist das Konto aktiv.
  - Ist die alte E-Mail-Adresse tot, schreibt das Mitglied an die Kontaktadresse. Ein Admin kann im Backend die E-Mail eines nicht zurückgeholten Kontos ändern und einen Link auslösen.
- **Einladungs-Mail an alle Altmitglieder:**
  - Wird als Befehl bzw. Backend-Aktion gebaut: in Stapeln, mit Protokoll, wer wann angeschrieben wurde, wiederholbar ohne Doppelversand.
  - Testversand an einzelne Adressen ist möglich.
  - Der **Massenversand ist gesperrt**, bis ein Admin ihn bewusst freigibt (Konfigurationsschalter, standardmässig aus). Dieser Schritt gehört nicht zu Phase 2.
- **Profil:**
  - Felder: Nickname, Avatar, Rang und Punkte, Mitglied seit, letzte Aktivität, Hobbies, Lieblingsserie, -film, -charakter und -musik, Homepage, Motto, Awards, Anzahl Forenbeiträge, Freunde, Bewertung, Gästebuch.
  - **Sichtbarkeit:**
    - E-Mail ist nie öffentlich.
    - Geburtsdatum und Wohnort sind standardmässig privat. Das Mitglied wählt je Feld: privat, nur Mitglieder oder öffentlich. Beim Geburtsdatum wählt es zusätzlich „nur Alter“ oder „volles Datum“.
  - Profile nicht zurückgeholter Altkonten zeigen nur Nickname, Rang, Mitglied seit und Forenbeiträge. Gästebuch und persönliche Angaben erscheinen erst nach dem Zurückholen.
  - Profile sind für Gäste sichtbar.
- **Einstellungen:** E-Mail und Passwort ändern, Benachrichtigungen, Sichtbarkeiten, Avatar hochladen (über Medialibrary, mit Grössenbegrenzung).
- **Konto löschen:**
  - Das Mitglied kann sein Konto löschen.
  - Forenbeiträge bleiben unter einem neutralen Platzhalter, ohne Profil.
  - Nachrichten, Gästebucheinträge und Profildaten werden gelöscht.
- **Import:**
  - Mitglieder kommen mit legacy_id. Übernommen: Profilfelder, Registrierung, letzter Login, Rollen (Administration und Forum-Moderation), Punkte- und Rangfelder.
  - Gelöschte Mitglieder (`users_geloescht`) werden nicht als Konto angelegt.
  - Avatare werden per Nickname zugeordnet.
  - Der Import ist idempotent und wiederholbar wie in Phase 1b.
- **Layout:**
  - Der Community-Bereich übernimmt die Struktur des alten STVC-Community-Bereichs: Navigation zu Forum, Mitgliedern und Profil, Anzeige des eigenen Rangs und der Punkte, neue Nachrichten. Das alte Frameset und Flash entfallen.
  - Umgesetzt im neuen Design mit den Tokens aus Phase 1, hell und dunkel, mobil zuerst.
  - Der Community-Kasten der Startseite wird zum Einstieg in die Community.

### Forum (2b)

- **Struktur:**
  - Kategorien und Foren mit Reihenfolge, Beschreibung und Punkten pro Beitrag (Standard 50).
  - Weitere Felder: Umfragen erlaubt, Zugriff (alle, nur Moderatoren, nur Admins, ersetzt die Altfelder exklusiv und spezial), Moderatoren (Mitglieder).
  - Pflege im Filament-Backend. Die Altstruktur wird 1:1 importiert.
- **Themen und Beiträge:**
  - Themen haben die Status offen, geschlossen und angepinnt, dazu Aufrufe und den letzten Beitrag.
  - Beiträge haben Autor (Mitglied, sonst Gastname aus dem Altdatensatz), Inhalt, Zeitpunkt, „bearbeitet am“ und den Status sichtbar oder ausgeblendet.
  - Pagination innerhalb des Themas. Bei durchschnittlich 133 Beiträgen pro Thema ist sie Pflicht, die Seitengrösse legt der Plan fest.
  - Ungelesen-Markierung pro Mitglied, auf Themenebene.
- **Neue Beiträge:**
  - Filaments RichEditor in Livewire-Formularen ausserhalb des Panels.
  - Erlaubt: Absätze, Zeilenumbrüche, fett, kursiv, unterstrichen, durchgestrichen, Listen, Zitate (auch Zitieren eines Beitrags), Links (nur http/https/mailto, mit `rel="nofollow ugc noopener"`), Bilder per URL (nur https), Code, Smileys.
  - Kein Upload von Bildern in Phase 2.
  - **Serverseitiger Filter (Allowlist)** auf alles, was gespeichert wird: Er entfernt Skripte, Event-Attribute, Styles, iframes und unbekannte Tags und Attribute. Er gilt für neue, bearbeitete und importierte Beiträge.
  - Ausgabe des gespeicherten, gefilterten HTML.
- **Altformat:**
  - Beim Import einmalig in gefiltertes HTML umwandeln: Dekodierung (latin1, URL, Entities), Pseudo-Tags, `{f}`-Format, Smileys als Bilder aus dem Projekt (die 15 Grafiken werden übernommen).
  - Bild-Links auf `http://` bleiben als Link, wenn sie nicht als https-Bild erlaubt sind.
  - Tests mit echten Beispielen jedes Formatierungsfalls.
- **Moderation im Frontend** (für Moderatoren des Forums und Admins, direkt an Thema und Beitrag):
  - Beitrag bearbeiten (mit Vermerk), ausblenden bzw. wieder einblenden, löschen.
  - **Beiträge zusammenfügen:** mehrere Beiträge desselben Themas zu einem.
  - Thema schliessen, öffnen, anpinnen, umbenennen und in ein anderes Forum verschieben.
  - **Themen zusammenfügen:** Die Beiträge wandern chronologisch in das Zielthema, das Quellthema leitet weiter.
  - **Gemeldete Beiträge:**
    - Mitglieder melden mit Grund.
    - Moderatoren sehen eine Liste im Frontend und erledigen bzw. verwerfen Meldungen.
  - **Verwarnung** eines Mitglieds mit Stufe 1–5 und Grund. Sie fliesst in die Punkteformel ein (2c). Sperren macht der Admin.
  - Jede Moderationsaktion wird protokolliert (activitylog, vorhanden).
- **Abos und Benachrichtigungen:**
  - Themen abonnieren. Die Alt-Favoriten werden als Abos übernommen.
  - E-Mail bei neuen Antworten, gebündelt und abschaltbar.
  - Hinweis im Community-Bereich.
- **Öffentlich lesbar** (Entscheid des Auftraggebers): Gäste lesen alle Foren mit Zugriff „alle“, auch die Altbeiträge. Schreiben nur Mitglieder. Öffentliche Themen kommen in Sitemap und Suchindex.
  - Mitglieder können nach dem Zurückholen ihre Altbeiträge **anonymisieren**: Ihr Nickname wird in allen ihren Beiträgen durch einen neutralen Platzhalter ersetzt, ohne Profil-Link.
  - Ein gelöschtes Konto wird ebenso umgestellt.
- **Suche** im Forum über Meilisearch: nur sichtbare Beiträge aus Foren, die der Besucher sehen darf.
- **Alte Forum-URLs:**
  - Die alten Pfade unter `community/forum/…` mit Thema-ID und Seite leiten per 301 auf die neuen Themen.
  - Die Ordner-Fallbacks in `legacy_folders` werden auf die neue Forum-Startseite umgestellt.

### Punkte und Ränge (2c)

- **Altes System übernehmen:**
  - Charakterpunkte = `round(((punkte/51) + (aktivitaetsquote*51) + (freunde*100) + (bewertung*1000) + (bonuspunkte*500) - delikte) / 5.7238)`.
  - Rang aus den Charakterpunkten:

| Rang | ab Charakterpunkten |
|------|---------------------|
| Kadett | (Start) |
| Fähnrich | 2'000 |
| Lieutenant | 4'000 |
| Lieutenant Commander | 6'000 |
| Commander | 8'000 |
| Captain | 10'000 |

  - Superuser bleibt Sonderrang für Admins.
  - Die genaue Bedeutung jeder Grösse in der Formel ist im Altcode nachzulesen. Dort steht auch, wie `freunde`, `bewertung` und `delikte` gezählt werden.
- **Punkte pro Aktion:**
  - Forenbeitrag 50 oder der Wert des Forums bzw. Themas.
  - Artikelkommentar 30, Teilnahme an einer Umfrage 5.
  - Happy Hour Montag bis Samstag 12–16 Uhr: doppelte Punkte.
  - Tageslimit 3'000, für Admins keines.
  - Löscht ein Moderator einen Beitrag, werden die Punkte dafür abgezogen.
- **Aktivitätsquote:** nach `includes/aktivitaetsquote.php`.
- **Familienpunkte** bleiben als übernommener Wert in der Formel und werden bis Phase 4 nicht verändert.
- **Startstand:** Punkte, Bonuspunkte, Familienpunkte und Rang aus dem Altdatensatz. Die Charakterpunkte werden mit der Formel neu berechnet und gegen die Altwerte geprüft. Abweichungen werden im Bericht der Abnahme erklärt.
- **Freunde:** Anfrage, Zustimmung, Stufe 0–5 wie im Altsystem, im Profil sichtbar. Import aus `freunde`.
- **Bewertungen:** Ein Mitglied bewertet ein anderes mit 1–10, eine Bewertung pro Paar, änderbar. Die Stufennamen kommen aus `bewertungen_bezeichnungen`. Import.
- **Umfragen:**
  - An Forenthemen, wo das Forum es erlaubt, und als Community-Umfragen mit Kommentaren.
  - Eine Stimme pro Mitglied. Ergebnis nach der Abstimmung sichtbar.
  - Import aus `stvcumfragen` und aus den Themen-Umfrageoptionen.
- **Statistik:** Rangliste nach Charakterpunkten. Wochen-, Monats- und Jahrespunkte wie `punktestatistiken`.
- **Backend:** Bonuspunkte vergeben und Punkte korrigieren, mit Protokoll.

### Persönliches (2d)

- **Private Nachrichten:**
  - Unterhaltungen zwischen zwei Mitgliedern, ungelesen-Zähler im Community-Layout, E-Mail-Benachrichtigung abschaltbar.
  - Import der echten Mitglied-zu-Mitglied-Nachrichten aus `messenger`. Der Import unterscheidet sie von den Systemmeldungen.
  - Nur Absender und Empfänger sehen sie. Jeder kann Nachrichten für sich löschen.
  - Mitglieder können andere blockieren.
- **Gästebuch:**
  - Einträge im Profil, öffentlich oder privat.
  - Private Einträge sehen nur Verfasser und Profilinhaber. Öffentliche Einträge zeigt das Profil erst, wenn der Inhaber sein Konto zurückgeholt hat.
  - Der Profilinhaber kann Einträge in seinem Gästebuch löschen.
  - Import aller 49'478 Einträge mit dem privat/öffentlich-Flag.
- **Artikelkommentare:**
  - Die in Phase 1b importierten Kommentare werden sichtbar, die Spam-Einträge von 2016 nicht.
  - Kommentare angemeldeter Altmitglieder hängen per Nickname am Konto, Gastkommentare zeigen den alten Namen ohne Link.
  - Neue Kommentare nur für angemeldete Mitglieder, mit Editor und Filter wie im Forum.
  - Moderation: ausblenden und löschen im Frontend.

## Rahmenbedingungen

- Stack und Qualität wie Phase 1:
  - Laravel 13, Filament 5, Livewire, Tailwind 4, Pest 4 mit Browser-Tests und `assertAccessible()` (hell und dunkel, 375 px).
  - Larastan Stufe 6, CI-Pflichtjobs, signierte Commits ohne KI-Hinweise.
- **Datenschutz:**
  - Keine Personendaten der Altmitglieder in Repo, Tests, Fixtures oder Doku. Tests arbeiten mit Factories.
  - `DATEN/` wird nie committet.
  - Private Inhalte tauchen nie in Suche, Sitemap, Feeds oder strukturierten Daten auf.
- **Sitemap:** Öffentliche Forenthemen kommen in die Sitemap, Profile nicht. Auf `noindex` stehen Profile nicht zurückgeholter Konten, Moderationsseiten und persönliche Seiten.
- **Performance:**
  - Foren mit vielen Themen und Themen mit vielen Seiten bleiben ohne N+1 (Tests mit Abfragezählung).
  - Zähler wie Beiträge, Antworten und letzter Beitrag stehen denormalisiert an Thema und Forum.
- **Importe:** Alle Altdaten-Importe sind idempotent und wiederholbar (`legacy_ids`), weil vor dem Livegang ein frischer Export eingespielt wird.

## Präzisierungen nach dem Builder-Check (meine Calls, korrigierbar)

- **Altcode als Referenz:** Er liegt unter `DATEN/legacy/homedir/public_html/` (Community: `community/`, Forum: `forum/`), die Dumps unter `DATEN/legacy/mysql/`. Umsetzende dürfen den **Code** lesen, um Formeln, Aktivitätsquote, Zählweisen und Formatierungsregeln exakt nachzubauen. Ins Repo kommen nur nachgebaute Logik und eigene Testfälle, keine kopierten Daten und keine Personendaten.
- **Sonderforen** (`spezial`, `exklusiv`):
  - Import mit Zugriffsstufe.
  - `moderation` → nur Moderatoren.
  - `administration` → nur Admins.
  - `schiffsrat` → nur Admins, bis Phase 4 den Schiffsrat baut.
  - `event` und alle übrigen → nach Zugriff des Forums.
  - `exklusiv` → nur Moderatoren, es sei denn, der Altcode zeigt eine andere Bedeutung.
  - Die Familienforen (eigene Datenbank) kommen erst mit den Familien in Phase 4.
- **Alle Altkonten** ausser den gelöschten werden importiert.
  - Einen Sperrstatus gibt es im Altsystem nicht als Feld.
  - Die Verwarnungen aus `users_delikte` werden übernommen (alle sind abgelaufen, `gueltig=0`).
  - Wen die Einladungs-Mail erreicht, z. B. nur Konten mit Login seit einem bestimmten Jahr, entscheidet der Auftraggeber beim Freigeben des Versands. Der Befehl bekommt dafür einen Filter.
- **Rollen von Altadmins und Altmoderatoren:** Sie werden importiert, sind aber erst wirksam, wenn das Konto zurückgeholt ist **und** ein Admin sie im Backend bestätigt hat. Sonst gäbe eine übernommene E-Mail-Adresse Moderations- oder Admin-Rechte.
- **Zuordnung per Nickname:**
  - Exakt, ohne Unterschied zwischen Gross- und Kleinschreibung, nach Trimmen.
  - Ohne Treffer: Gastname ohne Profil.
  - Der Import schreibt einen Bericht mit allen nicht zugeordneten Nicknames und ihrer Häufigkeit, ohne Inhalte. Eine manuelle Zuordnungsliste kann ergänzt werden.
  - Dieselbe Regel gilt für Forum-Moderatoren, Avatare, Gästebuch, Freunde, Bewertungen und Kommentare.
- **Eigene Beiträge:**
  - Mitglieder können eigene Beiträge jederzeit bearbeiten, mit Vermerk „bearbeitet am“.
  - Löschen dürfen sie nur ihren letzten Beitrag in einem Thema, solange noch niemand geantwortet hat. Sonst bitten sie die Moderation.
  - Beim Löschen werden die Punkte abgezogen.
- **Gästebuch-Altdaten:**
  - Der Verfasser steht als Nickname, Zuordnung nach der Regel oben.
  - Ein privater Eintrag ist für jede der beiden Seiten sichtbar, sobald diese Seite ihr Konto zurückgeholt hat.
  - Öffentliche Einträge erscheinen im Profil erst nach dem Zurückholen durch den Inhaber.
- **Konflikte bei der Registrierung:** Eine E-Mail-Adresse oder ein Nickname eines nicht zurückgeholten Altkontos führt zu „Konto zurückholen“ statt zu einem neuen Konto. Ohne Hinweis, ob die Adresse existiert, damit sich keine Mitglieder ausforschen lassen.
- **Punkte pro Beitrag:** Das Altthema hat ein eigenes Feld `punkteproeintrag`, wobei -1 den Wert des Forums bedeutet. Es wird übernommen, der Wert am Thema geht vor.

## Dem Umsetzenden überlassen

- Tabellen- und Klassenschnitt, Komponentenaufteilung, Seitengrössen.
- Wahl der Sanitizer-Bibliothek, z. B. `symfony/html-sanitizer`, mit Begründung.
- Wie die Punkteberechnung ausgelöst wird: sofort oder per Queue bzw. geplant.
- Exakte Gestaltung, solange sie der Struktur des alten Community-Bereichs folgt, dem Design aus Phase 1 entspricht und AA erfüllt.
- Grenzen der Rate-Limits und der Bündelung von Benachrichtigungen.
