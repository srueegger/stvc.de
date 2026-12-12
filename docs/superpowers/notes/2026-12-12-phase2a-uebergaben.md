# Phase 2a – Übergaben an die Folgepläne 2b–2d

Stand nach Abschluss von Plan 2a (Mitglieder, Branch `relaunch/phase2a`). Abnahme lokal in ddev
mit der echten alten Community-Datenbank am 12. Dezember 2026. Diese Notiz enthält nur Zahlen und
Abläufe, keine Namen, Nicknames oder Adressen von Altmitgliedern.

## Schnittstellen für 2b–2d

- **`App\Import\Legacy\LegacyNickname::resolve(string $nick): ?User`** – das importierte Konto zu
  einem Alt-Nickname (Forum, Gästebuch, Freunde usw. speichern Autoren als Nickname, nicht als
  ID). Die Auflösung läuft über die Legacy-ID (`legacy_ids`, Quelle `stvc.users`), findet also
  auch umbenannte Konten. `null` bei unbekannten, gelöschten (`users_geloescht`) oder
  übersprungenen Mitgliedern. Vergleich über `LegacyNickname::normalize()` (dekodiert, getrimmt,
  klein). Ergebnisse sind pro Lauf gecacht; `Importer::execute()` ruft `flush()` am Anfang jedes
  Importers auf.
- **`App\Members\Events\MemberAnonymized`** (`public readonly User $user`) – feuert, wenn ein
  Mitglied sein Konto löscht. Die Zeile bleibt als „Ehemaliges Mitglied“ bestehen, damit Beiträge,
  Nachrichten und Gästebucheinträge einen gültigen Autor behalten. Das Event läuft innerhalb der
  Transaktion von `AnonymizeMember`: Ein scheiternder Listener rollt die Anonymisierung zurück.
  2b (Forum) und 2d (Nachrichten, Gästebuch) hängen hier ihre eigene Behandlung an.
- **Community-Navigation in der Config:** `config('stvc.community.nav')`, gerendert von
  `x-layouts.community`. Einträge mit `label`, `url` oder `route` (benannte Route; die Config
  wird vor den Routen geladen) und `auth` (nur für Angemeldete). `{profile}` wird zur
  Profil-Adresse des Angemeldeten. Forum und Nachrichten kommen als weitere Einträge dazu.
- **Slots im Profil** (`resources/views/site/members/show.blade.php`):
  `@stack('member-profile.facts')` am Ende der Faktenliste (`<dl>`, also `<div><dt>…</dt><dd>…</dd></div>`
  pushen) und `@stack('member-profile.sections')` am Ende des Artikels für eigene Abschnitte
  (Forum, Freunde, Bewertung, Gästebuch). Kein leerer Kasten, wenn nichts gepusht wird. Profile
  nicht zurückgeholter Altkonten zeigen bewusst nur Nickname, Rang und „Mitglied seit“
  (`ProfilePresenter`); neue Abschnitte sollten dieselbe Regel beachten.
- **Profil-Routen:** `/mitglieder/{nickname}` nimmt jedes Zeichen (`rawurlencode`). Spätere
  Unterseiten eines Profils müssen vor `members.show` registriert werden.
- **Rang:** bis 2c gilt `legacy_rank`, sonst „Kadett“ (Ruling P2). 2c ersetzt das.

## Abnahme mit echten Daten

### Import (`stvc:import members awards`)

Erster Lauf auf der Dev-Datenbank (Phase-1-Inhalte und ein Admin-Konto vorhanden, 2a-Migrationen
vorher mit `migrate --force` nachgezogen; `users.name` hat danach die Kollation
`utf8mb4_uca1400_as_ci`):

| Kennzahl | Anzahl |
|---|---|
| Altkonten in `stvc.users` | 1'947 |
| Einträge in `users_geloescht` | 92 (keiner davon steht noch in `users`) |
| übernommen (angelegt) | 1'947 |
| übersprungen (gelöscht, Nickname-Kollision) | 0 |
| mit Team-Konto zusammengeführt (P6) | 0 – das bestehende Admin-Konto wurde nicht zusammengeführt |
| ohne E-Mail-Adresse | 4 (davon 3 ungültig gemeldet, 1 leer) |
| doppelte E-Mail-Adressen | 0 |
| Avatare zugeordnet | 439 (1 Datei abgewiesen: `FileUnacceptableForCollection`) |
| vorgemerkte Rollen (`pending_roles`) | 6 Konten: 3 × `admin`, 3 × `moderator` |
| Geburtsdatum nicht übernommen | 1'674 (1'660 = Anmeldetag, den die Altseite als Standard speicherte; 13 leer; 1 nach der Anmeldung) |
| Awards angelegt | 56 (1 Award ohne Grafik, nicht zugeordnet) |
| Award-Zuordnungen | 82 bei 43 Mitgliedern |

Die Schätzung im Plan (etwa 1'855 = 1'947 minus Gelöschte) ging davon aus, dass gelöschte
Mitglieder noch in `users` stehen. Das ist nicht so: `users_geloescht` ist disjunkt zu `users`.

Zweiter Lauf: Mitglieder 0 angelegt, 0 aktualisiert, 1'947 übersprungen; Awards 0 angelegt,
0 aktualisiert, 2'003 übersprungen. Der Award-Importer zählt unter „übersprungen“ zwei Dinge
zusammen: 56 unveränderte Award-Grafiken (`unchanged`) und 1'947 Mitglieder, deren Zuordnung
unverändert ist (`zuordnung_unveraendert`; auch Mitglieder ohne Awards zählen hier mit, jedes
Altkonto genau einmal). 56 + 1'947 = 2'003. Geänderte Zuordnungen erscheinen nicht als
„aktualisiert“, sondern in den Metriken `zuordnungen_neu`, `zuordnungen_entfernt` und
`mitglieder_mit_aenderung`.
Nach dem Zurückholen eines Altkontos und dessen Zurücksetzen (siehe unten) ebenfalls 0 Änderungen.

Die 412 Bildaufträge (Avatar-Varianten) liefen danach über `queue:work --stop-when-empty` ohne
Fehler durch. Diese Avatare lagen damals noch öffentlich unter dem Nickname; zur Umstellung
siehe „Fix-Welle nach dem Abschluss-Review“.

### Offene Punkte aus dem Ledger, geprüft

- Alt-Nicknames `.`, `..` oder mit `/`: **0**. Auch keine mit `%`, `?`, `#`, Leerzeichen oder
  Leerraum am Rand. 2 Nicknames enthalten eckige Klammern; beide Profile antworten mit 200.
- Nicht-ASCII-Zeichen (Akzente, Umlaute) in Alt-Nicknames: **0**. Damit auch 0 Kollisionen unter
  Ruling P4; akzentunabhängig verglichen ebenfalls 0 Gruppen.
- Gross/Klein-Dubletten unter den Alt-Nicknames: 0.

### Browser (Chromium headless im Web-Container gegen `https://stvc.ddev.site`)

Je hell und dunkel, 1280 px und 375 px: Mitgliederliste, Profil eines nicht zurückgeholten
Altkontos, Registrieren, Konto-Übersicht, Profil bearbeiten, eigenes öffentliches Profil,
Einstellungen, Konto zurückholen, Seite „Neues Passwort“, Konto nach dem Zurückholen. Alle 44
Aufrufe: Status 200, kein horizontales Scrollen, keine Konsolen- oder JS-Fehler.

Abläufe (Mails ausschliesslich in Mailpit, an erfundene `@example.test`-Adressen):

1. **Registrierung** eines erfundenen Testkontos → generische Antwortseite, eine
   Bestätigungsmail an genau die Testadresse; der Link bestätigt und meldet an (P7).
2. **Profil bearbeiten** (Ort, Motto) → Meldung „Dein Profil ist gespeichert.“, Motto erscheint im
   öffentlichen Profil.
3. **Konto löschen** beim Testkonto → abgemeldet, `/konto` leitet zur Anmeldung, das Profil
   antwortet mit 404. Die Zeile bleibt anonymisiert („Ehemaliges Mitglied“) in der Dev-Datenbank.
4. **Konto zurückholen** für ein Altkonto, dessen Adresse vorher auf eine Testadresse geändert
   wurde → Mail „Willkommen zurück auf stvc.de“ an genau die Testadresse, neues Passwort gesetzt,
   angemeldet auf `/konto`.
5. **Awards im Profil:** an einem Altkonto mit 3 Awards (vorübergehend als zurückgeholt markiert)
   3 Grafiken, keine kaputten Bilder; danach zurückgesetzt.

Zurücksetzen: Beim zurückgeholten Altkonto wurden `claimed_at`, `password`,
`email_verified_at`, `last_seen_at`, `remember_token`, `email` und die Rolle `mitglied` per SQL
zurückgenommen; ein erneuter Import stellte die Adresse und die Altwerte aus der Altdatenbank
wieder her (1 aktualisiert, danach 0). Keine `@example.test`-Adresse mehr in `users`.

Vor der Abnahme geprüft: `MAIL_MAILER=smtp` auf `127.0.0.1:1025`, dort lauscht Mailpit im
Web-Container und leitet nichts weiter.

### Einladung

`stvc:invite-legacy-members --dry-run --since-login-year=2010`: **478** offene Einladungen
(letzter Login ab 2010, nicht zurückgeholt, mit Adresse), davon 100 im nächsten Lauf (`--limit`).
Ohne Jahresfilter: 1'943. Nichts versendet, `member_invitations` leer.

## Fix-Welle nach dem Abschluss-Review

- **Sichtbarkeit „Nur Mitglieder“** gilt nur noch für `User::isVerifiedMember()`: bestätigte
  Adresse, nicht anonymisiert, kein offenes Altkonto. Unbestätigte Konten dürfen sich weiter
  anmelden (P7: Bestätigungsmail erneut anfordern), zählen sonst aber überall als Gast.
  Dieselbe Prüfung steckt in `canAccessPanel`: eine Team-Rolle auf einem unbestätigten Konto
  öffnet das Backend nicht. 2b–2d sollen für Mitgliederrechte `isVerifiedMember()` benutzen,
  nicht „angemeldet“.
- **Avatare (Ruling P13):** Originale liegen auf der privaten Disk `avatars_private`
  (`storage/app/avatars-private`, ohne `serve` und ausserhalb der Wurzel von `local`),
  öffentlich sind nur die Konversionen auf der Medien-Disk.
  Datei- und Medienname sind zufällig (`App\Members\AvatarFiles`), nie der Nickname, bei
  Uploads und beim Import. JPG/PNG/WebP werden nach WebP neu kodiert (EXIF und GPS entfernt,
  per Test belegt); animierte GIFs bekommen eine unveränderte Kopie als einzige Konversion
  `animated`. Upload höchstens 2 MB und 4000 × 4000 Pixel.
  Umstellung bestehender Avatare: `stvc:secure-avatars` (idempotent). Lokal einmal gelaufen:
  **439 umgestellt** (412 JPG, 27 GIF), 0 fehlgeschlagen; zweiter Lauf 0 umgestellt,
  439 bereits umgestellt. Danach kein Avatar-Original mehr auf der öffentlichen Disk.
  Nachtrag: Die erste private Ablage lag unter `storage/app/private/avatars` (Wurzel von `local`,
  dessen `serve`-Route mit Signatur ausliefert). Der Befehl verschiebt auch von dort; lokal
  erneut gelaufen: 439 verschoben, zweiter Lauf 0.
- **Backend-Profil:** Die E-Mail-Adresse ist dort nicht änderbar (Filament hätte die Bestätigung
  ohne Mail gelöscht und das Team-Konto ausgesperrt); Änderung über `/konto/einstellungen`.
- **Login-Sperre:** Der Limit-Schlüssel hängt nur noch von der eingegebenen Kennung und der IP
  ab, nie vom gefundenen Konto. Die Kennung wird gefaltet, wie die Datenbank vergleicht
  (`App\Members\LoginThrottleKey`: E-Mail nach `utf8mb4_unicode_ci`, Nickname nach
  `utf8mb4_uca1400_as_ci`, über `WEIGHT_STRING`), im Cache steht nur ein Hash. Dazu ein Limit
  pro IP (20 Fehlversuche in 10 Minuten).
- **Dashboard „Letzte Änderungen“:** Einträge der Mitgliederverwaltung (Log `members`) sehen nur
  Admins.
- **Reset-Tokens:** Passwortwechsel in den Konto-Einstellungen und Anonymisierung löschen offene
  Links beider Broker (`users`, `reclaim`).
- **1d:** Die Disk `avatars_private` muss auf Produktion privat bleiben und ins Backup; der Queue-Worker
  erzeugt die öffentlichen Konversionen.

## Entscheidung vor dem Livegang: Einladungsversand

Der echte Versand ist gesperrt (`STVC_INVITATIONS_ENABLED`). Vor dem Freischalten zu entscheiden:

- Ob überhaupt eingeladen wird und ab welchem Login-Jahr (2010: 478 Adressen; alle: 1'943). Viele
  alte Adressen dürften nicht mehr existieren: Bounces und Spam-Beschwerden belasten den Absender.
- Mailtext (`resources/views/mail/legacy-invitation.blade.php`) vorher per `--test=<eigene Adresse>`
  lesen und freigeben.
- Versand in Tranchen (`--limit`), Queue-Worker muss laufen, SPF/DKIM/DMARC des Absenders prüfen.

## Offene Punkte

Aus den Notizen des Ledgers:

- **1d – Trusted Proxies** konfigurieren, sonst gelten IP-Rate-Limits für alle Besucher gemeinsam.
- **1d – Queue-Worker in Produktion** nötig: Mails (Bestätigung, Zurückholen, Einladung,
  E-Mail-Wechsel) und Avatar-Varianten laufen über die Queue.
- **1d – `%2F` in Nicknames:** Webserver muss kodierte Schrägstriche durchlassen
  (nginx/`AllowEncodedSlashes`). In den echten Daten derzeit 0 betroffene Nicknames, neue
  Registrierungen sind aber nicht ausgeschlossen.
- **1d – `?email=` im Reset-Link** (Laravel-Standard) landet in Server-Logs: Log-Format prüfen
  oder den Link später umbauen.
- **Award-Namen pflegen:** Die Namen sind aus Dateinamen abgeleitet; Pflege im Backend in einem
  späteren Plan (2c) oder vor dem Livegang.
- **Verifizierung der Team-Konten:** Team-Konten müssen `email_verified_at` haben
  (`MustVerifyEmail`, Ruling P1). Das Admin-Konto der Dev-Datenbank ist verifiziert; auf
  Produktion vor dem Livegang für alle Team-Konten prüfen.
- **Vorgemerkte Rollen:** 6 Altkonten haben `admin` bzw. `moderator` vorgemerkt. Sie werden erst
  nach dem Zurückholen im Backend („Vorgemerkte Rollen bestätigen“) übernommen; bewusst
  entscheiden, wer davon im neuen System Rechte bekommt.

Zurückgestellte Kleinigkeiten aus den Reviews (Auswahl, vor dem Livegang ansehen):

- Rate-Limits: `throttle:10,1` und `throttle:6,1` teilen sich den Zähler (benannten Limiter
  einführen); kurzes Sperrfenster beim Passwort-Limit.
- Letzter-Admin-Sperre im Backend ohne `lockForUpdate` (Gleichzeitigkeit); ein offenes Altkonto
  mit Admin-Rolle zählt als Admin.
- Einladungslink nur 5 Minuten vor dem Ersetzen geschützt.
- Beim E-Mail-Wechsel: Maskierung kurzer Adressen praktisch ablesbar; Hinweis geht auch an
  Altadressen.
- Nach der Anonymisierung bleiben Zeit- und Punktefelder stehen; Dateilöschen nach dem Commit
  kann scheitern (Dateien bleiben liegen).
- Im Worker gescheiterter Einladungsversand lässt den Protokolleintrag stehen (die Person gilt
  als eingeladen).
- Eine einzelne gescheiterte Award-Grafik löst die Zuordnung bei nicht zurückgeholten Konten bis
  zum nächsten Lauf.
- `/Mitglieder` (gross) gibt 404 statt 301; Sortierung „Neueste“ (`COALESCE`) ohne Index.
- ZWNJ in persischen Namen wird bei der Registrierung abgewiesen.
- Kein Test für `Cache-Control: private` auf Seiten mit Benutzermenü; das Benutzermenü schliesst
  nicht mit Escape oder Klick ausserhalb.
- Kollation: `down()` der Migration `100000` setzt die Kollation nicht zurück.

## Entscheidungen während der Umsetzung (Rulings, korrigierbar)

- P1 [T1] Ruling: stvc:team-member und bestehende Team-Konten setzen email_verified_at (falls noch nicht), damit MustVerifyEmail keine Team-Logins bricht — Kosten falls falsch: Team muss Mail bestaetigen.
- P2 [alle] Ruling: Rang-Anzeige bis 2c = legacy_rank, sonst "Kadett" — Kosten: keine.
- P3 [T1] Ruling: alte, ungenutzte Spalte users.nickname (1a) wird entfernt; Nickname ist allein users.name (Plan) — zwei Nickname-Spalten waeren Fehlerquelle — Kosten: keine (nirgends benutzt ausser PanelAccessTest)
- P4 [T1,T2,T3,T6] Ruling: users.name bekommt Kollation utf8mb4_uca1400_as_ci (Gross/Klein egal, Akzente zaehlen: "Müller" ≠ "Muller"); Nicknames werden beim Speichern getrimmt — sonst kollidieren legitime Alt-Nicknames — Kosten: "Muller" und "Müller" koexistieren (verwechselbar).
- P5 [T1] Ruling: isLegacyUnclaimed ohne DB-Abfrage pro Aufruf: Spalte users.is_legacy (bool, Standard false), vom MemberImporter gesetzt — vermeidet N+1 in Listen — Kosten: keine.
- P6 [T2] Ruling: Kollision Altnickname mit bestehendem Team-Konto: stimmt die E-Mail (normalisiert) ueberein, wird das Altkonto mit dem Team-Konto zusammengefuehrt (legacy_id, is_legacy, Profil/Altwerte/Avatar uebernehmen, claimed_at bleibt gesetzt, pending_roles wie sonst); sonst ueberspringen + Report. stvc:team-member mit Nickname eines Altkontos: lehnt ab mit Hinweis auf Konto zurueckholen + Rolle im Backend — sonst verliert der Betreiber seine Altgeschichte — Kosten: falsch zusammengefuehrt nur bei identischer E-Mail (gleiche Person).
- P7 [T3] Ruling: nach der Registrierung KEIN Auto-Login; Antwort fuer neue und bekannte E-Mail identisch (gleiche Seite, gleicher Zustand). Der signierte Bestaetigungslink funktioniert ohne Anmeldung, bestaetigt und meldet an. "Link erneut senden" fuer Gaeste ueber Formular mit E-Mail (generische Antwort, Rate-Limit) — schliesst Enumeration ueber Login-Zustand — Kosten: ein Schritt mehr fuer Neue.
- P8 [T3] Ruling: Login bei unbekannter Kennung oder Konto ohne Passwort prueft einen Dummy-Hash (gleiche Rechenzeit) — Kosten: keine.
- P9 [T3] Ruling: Bestaetigungslink meldet nur an, wenn die Adresse dabei erst bestaetigt wird; bei bereits bestaetigter Adresse nur Hinweis + Link zum Login (kein wiederverwendbarer Anmeldelink) — Kosten: keine.
- P10 [T5] Ruling: Seitenlayout zeigt Session-Statusmeldungen (status/success) global an, damit "Willkommen zurueck" u. ae. auch auf der Startseite sichtbar sind — Kosten: keine.
- P11 [T7] Ruling: beim E-Mail-Wechsel bekommt die alte Adresse nach der Bestaetigung einen Hinweis (gequeued, ohne neue Adresse im Klartext, nur maskiert) — Standard gegen Kontoübernahme — Kosten: eine Mail mehr.
- P12 [T7] Ruling: Team-Konten (isTeamMember) koennen sich nicht selbst loeschen; Hinweis "Bitte wende dich an die Administration" — schuetzt letzten Admin und Redaktionskonten — Kosten: Team-Loeschung nur ueber Backend (T8).
- P13 [Final] Ruling: Avatar-Originale auf privater Disk, nur Konversionen oeffentlich; Dateinamen zufaellig (nie Nickname); EXIF via Konversion entfernt; bestehende Importe werden beim naechsten Import/Befehl umbenannt — Kosten: Migration der 439 lokalen Avatare.
