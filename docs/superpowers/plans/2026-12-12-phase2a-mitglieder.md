# Phase 2a – Mitglieder: Implementierungsplan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Mitglieder können sich registrieren, anmelden und ihr Altkonto zurückholen. Sie haben ein Profil mit Sichtbarkeitseinstellungen. Alle Altmitglieder sind importiert. Ein gesperrter Einladungsversand liegt bereit.

**Architecture:**
- Dasselbe `User`-Modell wie für das Redaktionsteam. Der Nickname ist `users.name`, eindeutig. Ein 1:1-`Profile` hält die Profilangaben.
- Die Anmeldeseiten sind eigene Livewire-Komponenten im Seitenlayout (kein Fortify). Sie nutzen den Password-Broker von Laravel (zusätzlicher Broker `reclaim` für Einladungslinks) und `MustVerifyEmail`.
- Der Import liest die alte Community-Datenbank über eine neue Verbindung `legacy_community` und folgt dem Importer-Muster aus 1b (`upsertByLegacy`, idempotent).

**Tech Stack:** Laravel 13, Livewire, Filament 5, spatie/permission, spatie/laravel-medialibrary, spatie/laravel-activitylog, Pest 4 mit Browser-Tests, Tailwind 4.

**Spec:** `docs/superpowers/specs/2026-12-12-phase2-community-design.md` (Abschnitte „Mitglieder (2a)“, „Präzisierungen nach dem Builder-Check“, „Rahmenbedingungen“). Vorgängerplan und Muster: `docs/superpowers/plans/2026-12-02-phase1c-frontend.md`.

## Global Constraints

**Qualität und Werkzeuge**
- Alles über ddev (`ddev exec …`, `ddev composer …`). Vor jedem Commit `timeout 600 ddev composer check` grün: Pint, Larastan Stufe 6 mit 0 Fehlern, Unit/Feature, Browser.
- Testläufe immer mit `timeout`. Vor Läufen nach Dateiänderungen `ddev mutagen sync`. Verwaiste `playwright run-server`-Prozesse beenden.
- Testhelfer bekommen eindeutige Präfixe, keine generischen globalen Funktionsnamen (Ruling P30 aus 1c).

**Commits**
- Deutsche Commit-Nachrichten, ohne Hinweis auf KI oder Claude, ohne Co-Authored-By.
- Signiert über 1Password: Hängt die Signatur, einmal wiederholen. Scheitert sie erneut, stoppen und alles gestaged lassen. Nie `--no-gpg-sign`.

**Daten und Datenschutz**
- Nichts aus `DATEN/` ins Repo. Der Altcode unter `DATEN/legacy/homedir/public_html/` darf **gelesen** werden, um Formate und Regeln nachzubauen.
- Keine Personendaten von Altmitgliedern in Tests, Fixtures, Doku oder Reports. Testdaten nur aus Factories bzw. erfundenen Fixture-Zeilen.
- Datenschutz-Invarianten:
  - E-Mail ist nie öffentlich.
  - Geburtsdatum und Wohnort sind standardmässig privat (`Visibility::Private`).
  - Grösse, Gewicht, BMI, IP und alte Passwort-Hashes werden nie übernommen.
  - Profile nicht zurückgeholter Altkonten zeigen nur Nickname, Rang, „Mitglied seit“ und Forenbeiträge (in 2a ist die Zahl noch 0 bzw. ausgeblendet) und haben `noindex`.

**Ausgabe und Darstellung**
- Plain-Text immer escaped ausgeben (`{{ }}`).
- Alle Seiten ab 375 px voll bedienbar, hell und dunkel. `assertAccessible()` aus `tests/Pest.php` für jede neue Seite in beiden Modi und mobil.
- Sprache der Oberfläche: Deutsch, Du-Form wie im übrigen Frontend.
- Neue Routen ausserhalb der Präfixe kommen in `Page::RESERVED_SLUGS` **und** `RedirectResolver::SITE_PREFIXES`: `mitglieder`, `konto`, `anmelden`, `abmelden`, `registrieren`, `konto-zurueckholen`, `passwort-zuruecksetzen`, `email-bestaetigen`.

**Konten und Sicherheit**
- Antworten dürfen nie verraten, ob eine E-Mail-Adresse registriert ist (Registrierung, Zurückholen, Passwort vergessen).
- Der Einladungs-Massenversand ist gesperrt, solange `config('stvc.community.invitations_enabled')` nicht `true` ist (Standard `false`, Env `STVC_INVITATIONS_ENABLED`).

## Review Focus

1. **Altkonto ohne Passwort:** Anmeldeversuch, Filament-Login und „Passwort vergessen“ mit einem nicht zurückgeholten Altkonto. Erwartet wird kein Login, kein Fehler 500 und immer der Weg „Konto zurückholen“. Test in Task 3 und 4.
2. **Doppelte oder ungültige E-Mail-Adressen in den Altdaten:** Erwartet wird, dass der Import nicht abbricht, die Adresse nach der Regel aus Task 2 zuordnet und den Fall im Bericht ohne Adresse meldet. Test in Task 2.
3. **Nicknames mit Umlauten, Leerzeichen, Sonderzeichen oder nur abweichender Gross-/Kleinschreibung:** Erwartet werden Profil-URLs ohne 404 oder Kollision und eine Registrierung, die „Kirk“ ablehnt, wenn „kirk“ existiert. Tests in Task 1, 3 und 6.
4. **Enumeration:** Registrierung bzw. Zurückholen mit einer existierenden E-Mail-Adresse liefert dieselbe Antwort und Statusmeldung wie mit einer unbekannten. Test in Task 3 und 4.
5. **Private Felder:** Geburtsdatum und Wohnort mit Sichtbarkeit `Members` erscheinen für Gäste weder im HTML noch in den Meta-Angaben oder JSON-LD. Test in Task 6.

---

### Task 1: Datenmodell Mitglieder

**Files:**
- Create:
  - `database/migrations/2026_12_12_100000_extend_users_for_members.php`
  - `database/migrations/2026_12_12_100100_create_profiles_table.php`
  - `app/Models/Profile.php`, `database/factories/ProfileFactory.php`
  - `app/Members/Visibility.php`, `app/Members/BirthdayDisplay.php`
- Modify: `app/Models/User.php`, `database/factories/UserFactory.php`, `database/seeders/RoleSeeder.php`
- Test: `tests/Feature/Members/MemberModelTest.php`

**Interfaces:**
- Produces:
  - **Spalten in `users`:** `name` unique (Nickname; Kollation ist case-insensitive); `email` nullable unique; `password` nullable; `claimed_at` datetime nullable; `legacy_registered_at` datetime nullable; `last_login_at`, `last_seen_at` datetime nullable; `pending_roles` json nullable; `anonymized_at` datetime nullable.
  - **Altwerte für 2c** (unsigned int, Standard 0): `points`, `bonus_points`, `family_points`, `activity_rate`, `legacy_character_points`; dazu `legacy_rank` string nullable.
  - **`profiles`:** `user_id` (unique, cascade), `birthday` date nullable, `birthday_visibility`, `birthday_display`, `location` string nullable, `location_visibility`.
  - **Textfelder in `profiles`** (string bzw. text nullable): `hobbies`, `favorite_series`, `favorite_film`, `favorite_character`, `favorite_music`, `homepage_url`, `homepage_name`, `motto`.
  - **`Visibility`:** enum `Private`, `Members`, `Public` (Werte `private`, `members`, `public`) mit `isVisibleTo(?User $viewer, User $owner): bool`. Der Inhaber sieht immer alles.
  - **`BirthdayDisplay`:** enum `Age`, `Full`.
  - **Methoden an `User`:**
    - `isClaimed(): bool` (claimed_at gesetzt), `isLegacyUnclaimed(): bool` (hat legacy_id und claimed_at null).
    - `displayName(): string` (bei `anonymized_at` „Ehemaliges Mitglied“).
    - `profile(): HasOne`.
    - `profileUrl(): ?string` (null bei anonymisiert).
  - Medialibrary-Collection `avatar` (singleFile) mit Konversionen `thumb` 96×96 und `profile` 256×256. `User` implementiert dafür `HasMedia`.
  - `User implements MustVerifyEmail`.
  - Rollen `mitglied` und `moderator` im RoleSeeder (zusätzlich zu den bestehenden).
  - Factory-States: `legacyUnclaimed()`, `claimed()`, `anonymized()`.

- [ ] **Step 1: Failing Tests** – `MemberModelTest`:
  - Nickname eindeutig ohne Unterschied zwischen Gross- und Kleinschreibung: Mit `kirk` vorhanden scheitert `User::factory()->create(['name' => 'Kirk'])` an einer `UniqueConstraintViolationException`.
  - Zwei Benutzer mit `email = null` sind erlaubt.
  - `Visibility::Members->isVisibleTo(null, $owner)` ist `false`, `…->isVisibleTo($member, $owner)` ist `true`. `Private` ist nur für den Inhaber sichtbar.
  - `legacyUnclaimed()` → `isLegacyUnclaimed()` true, `password` null. `anonymized()` → `displayName()` „Ehemaliges Mitglied“, `profileUrl()` null.
  - Ein neues Profil hat `birthday_visibility` und `location_visibility` gleich `Visibility::Private`.
  - Bestehende Team-Benutzer (`stvc:team-member`) funktionieren weiter (vorhandene Tests bleiben grün).
- [ ] **Step 2:** `timeout 180 ddev exec ./vendor/bin/pest tests/Feature/Members/MemberModelTest.php` → FAIL.
- [ ] **Step 3:** Migrationen, Modelle, Enums, Factory-States und RoleSeeder umsetzen. `User` implementiert `LegacyMapped` wie die übrigen importierten Modelle.
- [ ] **Step 4:** Test → PASS. Danach `timeout 600 ddev composer check` grün.
- [ ] **Step 5: Commit** – „Mitglieder: Datenmodell für Nickname, Profil und Altkonten“

### Task 2: Import der Altmitglieder

**Files:**
- Create: `app/Import/Importers/MemberImporter.php`, `app/Import/Legacy/LegacyNickname.php`
- Modify:
  - `config/database.php` (Verbindung `legacy_community`)
  - `app/Import/ImporterRegistry.php` (Key `members`, steht in `ORDER` vor `authors`)
  - `tests/Support/LegacyFixtures.php`, `tests/Fixtures/Legacy/schema.sql` (Alttabellen `users`, `users_geloescht` mit Präfix)
  - `phpunit.xml`, `.env.example`, `README.md` (Abschnitt „Altdaten laden“)
- Test: `tests/Feature/Import/MemberImportTest.php`

**Interfaces:**
- Produces:
  - **Verbindung `legacy_community`:** wie `legacy`, Datenbank `env('LEGACY_COMMUNITY_DB_DATABASE', 'legacy_stvc')`, Präfix `env('LEGACY_COMMUNITY_DB_PREFIX', '')`. In `phpunit.xml`: Datenbank `test`, Präfix `legacy_stvc_`, weil die Alttabelle `users` sonst mit der eigenen kollidiert.
  - **`LegacyNickname::normalize(string $nick): string`:** trimmen, dekodieren wie die übrigen Alttexte (`LegacyText`), Vergleichsschlüssel in Kleinschreibung über `mb_strtolower`.
  - **`LegacyNickname::resolve(string $nick): ?User`:** sucht das importierte Konto über den normalisierten Nickname, mit Cache pro Lauf. Spätere Importer (2b–2d) nutzen genau diese Methode.
  - Importer-Key `members`, Report-Typ `members`.

**Regeln, wörtlich umsetzen:**
- **Übernommen werden:**
  - nickname → `name`; email → `email`; `zeit` → `legacy_registered_at`; `letzterlogin` → `last_login_at`.
  - `alter_angabe` → `profiles.birthday`, nur bei gültigem Datum, sonst null mit Warnung ohne Wert.
  - wohnort, hobbies, serie, film, charakter, musik, homepage, homepagename, motto → Profil.
  - punkte, bonuspunkte, familiepunkte, aktivitaetsquote, charakterpunkte → die Altwert-Spalten; rang → `legacy_rank`.
  - administration=`1` → `pending_roles` enthält `admin`; forummoderation=`1` → `moderator`.
  - Die Rollen werden **nicht** zugewiesen, nur vorgemerkt.
- **Nicht übernommen werden:** passwort, original_passwort, ip, groesse, gewicht, bmi, geschlecht, reset_token und alle Felder für Chat, Quartier, Lotto und TrekCards.
- `password` = null, `claimed_at` = null, `email_verified_at` = null.
- Nicknames in `users_geloescht` werden übersprungen und im Report gezählt.
- **E-Mail:**
  - trimmen und klein schreiben; ungültig nach `filter_var(FILTER_VALIDATE_EMAIL)` → null, mit Warnung ohne Adresse.
  - Bei Dubletten bekommt das Konto mit dem jüngsten `letzterlogin` die Adresse, die anderen null.
  - Die Warnung nennt nur die Legacy-ID, nie die Adresse.
- **Kollision eines Altnicknames mit einem bestehenden Team-Konto** (Gross- und Kleinschreibung egal): Das Altkonto wird übersprungen und im Report gemeldet. Das Team-Konto bleibt unverändert.
- **Avatar:** Datei `community/graphics/usergraphics/<nickname>.{jpg,gif,png}` unter `STVC_LEGACY_PUBLIC_HTML`, der Dateiname ohne Unterschied zwischen Gross- und Kleinschreibung verglichen. Sie wird nur angehängt, wenn sich die Datei geändert hat (gleiches Muster wie `MediaImporter`).
- Idempotent über `legacy_ids`: Ein zweiter Lauf ändert nichts und meldet alles als unverändert. Ein Konto, das schon zurückgeholt ist, wird nicht mehr überschrieben, weder Profil noch E-Mail.

- [ ] **Step 1: Failing Tests** – `MemberImportTest`, mit erfundenen Fixture-Zeilen:
  - Ein Mitglied mit allen Feldern wird korrekt übernommen. Grösse, Gewicht und IP landen nirgends (die Prüfung durchsucht `users` und `profiles` nach den Fixture-Werten).
  - Gelöschtes Mitglied → kein Konto.
  - Zwei Konten mit derselben Adresse in anderer Schreibweise → nur das mit dem jüngeren Login hat sie.
  - Ungültige Adresse → null.
  - Admin-Flag → `pending_roles == ['admin']`, `hasRole('admin')` false.
  - Avatar `Kirk.JPG` wird `kirk` zugeordnet.
  - Zweiter Lauf → 0 geändert.
  - Zurückgeholtes Konto mit geändertem Motto bleibt nach erneutem Import unverändert.
  - Kollision mit dem Team-Konto `Admin` → übersprungen.
  - `LegacyNickname::resolve(' KIRK ')` findet `kirk`.
- [ ] **Step 2:** `timeout 180 ddev exec ./vendor/bin/pest tests/Feature/Import/MemberImportTest.php` → FAIL.
- [ ] **Step 3:** Implementieren. Die Dekodierung der Alttexte (latin1, URL-kodiert, Entities) über die vorhandenen Helfer in `app/Import/Legacy/LegacyText.php`. Die Datumsformate von `zeit`, `letzterlogin` und `alter_angabe` im Altcode nachlesen.
- [ ] **Step 4:** Test → PASS. Danach `timeout 600 ddev composer check`.
- [ ] **Step 5: Commit** – „Import: Altmitglieder mit Profil und Avatar“

### Task 3: Anmelden, Abmelden, Registrieren, E-Mail bestätigen

**Files:**
- Create:
  - `app/Livewire/Auth/Login.php`, `app/Livewire/Auth/Register.php`, `app/Http/Controllers/Auth/LogoutController.php`
  - `app/Http/Controllers/Auth/VerifyEmailController.php`
  - Views unter `resources/views/livewire/auth/`, `resources/views/site/auth/verify-email.blade.php`
  - `app/Notifications/RegistrationAttemptForExistingEmail.php`
- Modify: `routes/web.php`, `app/Models/Page.php` (RESERVED_SLUGS), `app/Routing/RedirectResolver.php` (SITE_PREFIXES), `bootstrap/app.php` (Ziel nach Login: Startseite, `redirectGuestsTo`: `/anmelden`)
- Test: `tests/Feature/Auth/MemberAuthTest.php`, `tests/Browser/AuthPagesTest.php`

**Interfaces:**
- Produces:
  - **Routen:** `login` (`/anmelden`), `logout` (POST `/abmelden`), `register` (`/registrieren`), `verification.notice` (`/email-bestaetigen`), `verification.verify` (`/email-bestaetigen/{id}/{hash}`, signed), `verification.send` (POST).
  - **Middleware-Gruppe `member`:** `auth` + `verified`, für alle späteren Mitgliederseiten.

**Regeln:**
- **Login:**
  - Mit Nickname oder E-Mail plus Passwort. „Angemeldet bleiben“ ist möglich.
  - Rate-Limit 5 Versuche pro Minute je Kennung und IP.
  - Bei fehlgeschlagenem Login immer „Nickname/E-Mail oder Passwort falsch“, auch bei Altkonten ohne Passwort. Die Seite zeigt dauerhaft den Hinweis „Altes STVC-Konto? Konto zurückholen“ mit Link.
  - Erfolgreicher Login setzt `last_login_at`.
- **Registrierung:**
  - Felder: Nickname (3–30 Zeichen, Buchstaben inkl. Umlaute, Ziffern, Leerzeichen, `-`, `_`, `.`; nicht nur Ziffern), E-Mail, Passwort (min. 10 Zeichen, bestätigt).
  - **Spamschutz:**
    - Honeypot-Feld `website`, gefüllt → stille Ablehnung mit derselben Erfolgsmeldung.
    - Mindestausfüllzeit 3 Sekunden über einen signierten Zeitstempel im Formular.
    - Rate-Limit 3 Registrierungen pro Stunde je IP.
    - Die IP wird nicht gespeichert.
  - Belegter Nickname, auch eines Altkontos oder in anderer Schreibweise: Validierungsfehler „Dieser Nickname ist vergeben. Ist es dein altes Konto? Konto zurückholen“.
  - **Bereits registrierte E-Mail:** Es wird kein Konto angelegt. Die Antwort ist identisch zur erfolgreichen Registrierung („Wir haben dir eine E-Mail geschickt …“). Der Inhaber der Adresse bekommt `RegistrationAttemptForExistingEmail` mit Link auf „Konto zurückholen“ bzw. „Passwort vergessen“.
  - Neues Konto: Rolle `mitglied`, ein leeres Profil, `claimed_at` = jetzt, E-Mail-Bestätigung schicken, angemeldet auf `/email-bestaetigen` weiterleiten.
- Die Mailtexte sind deutsch und in Markdown-Mails im STVC-Stil gesetzt, Absender aus `MAIL_FROM_*`.

- [ ] **Step 1: Failing Tests** – `MemberAuthTest`:
  - Login per Nickname und per E-Mail.
  - Falsches Passwort.
  - Altkonto ohne Passwort → gleiche Fehlermeldung, kein 500.
  - Sechster Versuch → 429-Meldung.
  - Registrierung legt ein Konto mit Rolle `mitglied` an und verschickt die Bestätigung (`Notification::fake`).
  - `Kirk` bei vorhandenem `kirk` → Fehler mit Link.
  - Bekannte E-Mail → identische Antwort wie eine unbekannte (gleicher Text, gleiches Ziel), kein neues Konto, `RegistrationAttemptForExistingEmail` an den Inhaber.
  - Honeypot gefüllt → kein Konto, gleiche Antwort.
  - Zu schnell abgeschickt → kein Konto.
  - Bestätigungslink setzt `email_verified_at`.
  - Eine `member`-Route ohne Bestätigung leitet nach `/email-bestaetigen` um.
  - Abmelden per POST.
  - Neue Slugs sind in `RESERVED_SLUGS` und `SITE_PREFIXES`.
- [ ] **Step 2:** Test → FAIL.
- [ ] **Step 3:** Implementieren.
- [ ] **Step 4:** Test → PASS. Browser: `/anmelden`, `/registrieren` und `/email-bestaetigen` mit `assertAccessible()` hell und dunkel, dazu ein Test auf 375 px ohne horizontales Scrollen. `timeout 600 ddev composer check`.
- [ ] **Step 5: Commit** – „Mitglieder: Anmelden, Registrieren und E-Mail bestätigen“

### Task 4: Konto zurückholen und Passwort vergessen

**Files:**
- Create:
  - `app/Livewire/Auth/RequestReset.php`, `app/Livewire/Auth/ResetPassword.php`
  - `app/Notifications/ResetPasswordNotification.php`, `app/Notifications/ReclaimAccountNotification.php`
  - `app/Members/ClaimAccount.php`
- Modify: `config/auth.php` (Broker `reclaim`: Tabelle `password_reset_tokens`, `expire` 10080 Minuten; Broker `users` bleibt bei 60), `routes/web.php`, `app/Models/User.php` (`sendPasswordResetNotification`)
- Test: `tests/Feature/Auth/ReclaimAccountTest.php`, Browser in `tests/Browser/AuthPagesTest.php`

**Interfaces:**
- Produces:
  - **Routen:** `password.request` (`/konto-zurueckholen`, eine Seite für „Konto zurückholen“ und „Passwort vergessen“), `password.reset` (`/passwort-zuruecksetzen/{token}`).
  - **`ClaimAccount::handle(User $user, string $password): void`:** setzt das Passwort, `claimed_at` (falls leer), `email_verified_at` (falls leer, weil der Link die Adresse belegt) und die Rolle `mitglied`. Die Rollen aus `pending_roles` bleiben nur vorgemerkt.
  - **`ReclaimAccountNotification`:** wird von Task 8 (Backend-Link) und Task 9 (Einladung) mit einem Token des Brokers `reclaim` genutzt.

**Regeln:**
- Eingabe: Nickname **oder** E-Mail. Die Antwort ist immer „Wenn ein Konto dazu existiert, haben wir eine E-Mail geschickt“.
- Konto ohne E-Mail → keine Mail. Die Seite nennt immer den Kontaktweg (Link auf die Seite `kontakt`).
- Nicht zurückgeholtes Altkonto → `ReclaimAccountNotification` mit Text „Willkommen zurück auf stvc.de …“. Normales Konto → `ResetPasswordNotification`.
- Rate-Limit 3 Anfragen pro 10 Minuten je Kennung und IP.
- Zurücksetzen → `ClaimAccount`, Login, Weiterleitung auf `/konto` mit der Meldung „Willkommen zurück“. Ein abgelaufener oder ungültiger Token führt zur verständlichen Meldung mit Link zum erneuten Anfordern.
- Anonymisierte Konten können nichts anfordern.

- [ ] **Step 1: Failing Tests** – `ReclaimAccountTest`:
  - Altkonto per Nickname → `ReclaimAccountNotification`.
  - Per E-Mail in anderer Schreibweise → dieselbe Mail.
  - Unbekannte Kennung → identische Antwort, keine Mail.
  - Konto ohne E-Mail → identische Antwort, keine Mail.
  - Token einlösen → `isClaimed()`, Passwort gesetzt, `email_verified_at` gesetzt, eingeloggt, `pending_roles` unverändert und **keine** Rolle `admin`.
  - Token nach 7 Tagen und 1 Minute (Broker `reclaim`) → abgelehnt.
  - Normaler Reset nach 61 Minuten → abgelehnt.
  - Vierte Anfrage → Rate-Limit.
- [ ] **Step 2:** Test → FAIL.
- [ ] **Step 3:** Implementieren.
- [ ] **Step 4:** Test → PASS. Beide Seiten im Browser mit `assertAccessible()`. `timeout 600 ddev composer check`.
- [ ] **Step 5: Commit** – „Mitglieder: Konto zurückholen und Passwort vergessen“

### Task 5: Community-Layout und Benutzermenü

**Files:**
- Create:
  - `resources/views/components/site/user-menu.blade.php`
  - `resources/views/components/layouts/community.blade.php` (erweitert `x-layouts.site`)
  - `app/Http/Middleware/TouchLastSeen.php`
- Modify:
  - `resources/views/components/site/header.blade.php`, `resources/views/components/site/nav.blade.php`
  - `bootstrap/app.php` (TouchLastSeen in der `web`-Gruppe)
  - `resources/views/site/home.blade.php` (Community-Kasten: Links „Registrieren“ / „Anmelden“ bzw. „Zu deinem Profil“)
- Test: `tests/Feature/Members/CommunityLayoutTest.php`, `tests/Browser/CommunityLayoutTest.php`

**Interfaces:**
- Produces:
  - **`<x-layouts.community :meta="$meta">`:** Seitenlayout plus Community-Unternavigation mit den Einträgen „Mitglieder“ (`/mitglieder`) und, wenn angemeldet, „Mein Profil“ und „Konto“. Die Einträge „Forum“ und „Nachrichten“ kommen in 2b/2d hinzu: Die Unternavigation liest ihre Einträge aus `config('stvc.community.nav')`, damit spätere Pläne nur Konfiguration ergänzen.
  - **Benutzermenü im Kopf:**
    - Gast: „Anmelden“, „Registrieren“.
    - Angemeldet: Avatar oder Initiale, Nickname, Rang (`legacy_rank` bzw. „Kadett“), Menü mit Profil, Konto, Abmelden.
    - Auf Mobilgeräten im bestehenden Menü des Kopfs.
  - Struktur nach dem alten Community-Bereich (Navigation, eigener Rang sichtbar), ohne Frameset und Flash. Vorlage zum Nachlesen: `community/` im Altcode.
- `TouchLastSeen` schreibt `last_seen_at` höchstens alle 5 Minuten pro Benutzer, ohne Event und ohne Bump des Seiten-Caches.
- Der Seiten-Cache (`SiteCache`) darf keine benutzerabhängigen Teile enthalten. Das Benutzermenü wird nie gecacht.

- [ ] **Step 1: Failing Tests:**
  - Gast sieht „Anmelden“ und „Registrieren“.
  - Angemeldet: Nickname, Rang und Profil-Link sichtbar.
  - Nach einer gecachten Startseite sieht ein anderer Benutzer nicht den Namen des vorigen (zwei Benutzer nacheinander, Cache warm).
  - `last_seen_at` wird gesetzt und innerhalb von 5 Minuten nicht erneut geschrieben (`DB::listen` zählt keine zweite Update-Abfrage).
- [ ] **Step 2:** Test → FAIL.
- [ ] **Step 3:** Implementieren.
- [ ] **Step 4:** Test → PASS. Browser: Startseite angemeldet und als Gast, hell und dunkel, 375 px mit geöffnetem Menü, `assertAccessible()`. `timeout 600 ddev composer check`.
- [ ] **Step 5: Commit** – „Community: Layout, Unternavigation und Benutzermenü“

### Task 6: Profilseite und Mitgliederliste

**Files:**
- Create:
  - `app/Http/Controllers/Site/MemberIndexController.php`, `app/Http/Controllers/Site/MemberProfileController.php`
  - `resources/views/site/members/index.blade.php`, `resources/views/site/members/show.blade.php`
  - `app/Members/ProfilePresenter.php`
- Modify: `routes/web.php`, `config/stvc.php` (`legacy_folders`, `community` bleibt `/`), `app/Routing/RedirectResolver.php` (falls für Altprofil-URLs nötig)
- Test: `tests/Feature/Members/MemberProfileTest.php`, `tests/Browser/MemberPagesTest.php`

**Interfaces:**
- Produces:
  - **Routen:** `members.index` (`/mitglieder`), `members.show` (`/mitglieder/{nickname}`). Der Nickname ist in der URL rawurlencoded, die Suche erfolgt ohne Unterschied zwischen Gross- und Kleinschreibung. Weicht die Schreibweise ab, folgt ein 301 auf die gespeicherte Schreibweise.
  - **`ProfilePresenter::for(User $owner, ?User $viewer): array`:** liefert nur die Felder, die der Betrachter sehen darf. Die View erhält ausschliesslich dieses Array, nie das Modell für private Felder.
  - Mitglied ohne passendes Profil → 404. Anonymisiert → 404.

**Regeln:**
- **Profil:**
  - Avatar (sonst gestalteter Platzhalter mit Initiale), Nickname, Rang, „Mitglied seit“ (`legacy_registered_at` sonst `created_at`), „zuletzt aktiv“ (nur Monat und Jahr).
  - Felder: Hobbies, Lieblingsserie, -film, -charakter und -musik, Homepage (Link mit `rel="nofollow ugc noopener"`, nur http/https), Motto.
  - Geburtsdatum bzw. Alter und Wohnort nach `Visibility`.
  - Bereiche für Forum, Freunde, Bewertung und Gästebuch sind in 2a nicht vorhanden. Sie werden später über Platzhalter-Slots der View ergänzt (benannte `@stack`- bzw. Slot-Stellen, kein leerer Kasten).
- **Nicht zurückgeholtes Altkonto:** nur Nickname, Rang, „Mitglied seit“. Meta `noindex`, ohne Profiltexte.
- Profile sind nicht in der Sitemap.
- **Mitgliederliste:**
  - Paginiert, 30 pro Seite, `onEachSide(1)`.
  - Sortierung nach Nickname (Standard), Neueste oder Rang (`legacy_character_points` absteigend).
  - Suche nach Nickname (Präfix), Filter „nur aktive Konten“ (zurückgeholt oder neu).
  - Ohne N+1: Avatar-Medien eager.
  - Ab Seite 2 `noindex` (P32).
- **Alte Profil-URLs:** Das Format im Altcode nachlesen (z. B. `community/profil.php?…`). Sie leiten per 301 auf `/mitglieder/{nickname}`, unbekannte Mitglieder auf `/mitglieder`. Umsetzung im `RedirectResolver` vor dem Ordner-Fallback, mit eigenem Test.

- [ ] **Step 1: Failing Tests** – `MemberProfileTest`:
  - Öffentliches Profil zeigt die freigegebenen Felder.
  - Geburtsdatum und Wohnort mit `Members`: Gast sieht sie weder im HTML noch in Meta oder JSON-LD, ein angemeldetes Mitglied schon. Bei `Age` steht das Alter, nicht das Datum.
  - Altkonto nicht zurückgeholt → kein Motto, `noindex`.
  - `/mitglieder/KIRK` → 301 auf `/mitglieder/kirk`.
  - Nickname mit Umlaut und Leerzeichen erreichbar.
  - Anonymisiert → 404.
  - Liste: Sortierung nach Rang korrekt; Abfragezahl stabil (`assertQueryCountStable`).
  - Alte Profil-URL → 301.
  - E-Mail nie im HTML: Die Adresse wird gegen die Antwort geprüft.
- [ ] **Step 2:** Test → FAIL.
- [ ] **Step 3:** Implementieren.
- [ ] **Step 4:** Test → PASS. Browser: Profil und Liste hell und dunkel und auf 375 px, `assertAccessible()`. `timeout 600 ddev composer check`.
- [ ] **Step 5: Commit** – „Mitglieder: Profilseite und Mitgliederliste“

### Task 7: Kontoeinstellungen und Konto löschen

**Files:**
- Create:
  - `app/Livewire/Account/ProfileSettings.php`, `app/Livewire/Account/AccountSettings.php`
  - `app/Http/Controllers/Account/AccountController.php`
  - `app/Members/AnonymizeMember.php`, `app/Members/Events/MemberAnonymized.php`
  - Views unter `resources/views/livewire/account/`, `resources/views/site/account/`
- Modify: `routes/web.php`
- Test: `tests/Feature/Members/AccountSettingsTest.php`, `tests/Browser/AccountPagesTest.php`

**Interfaces:**
- Produces:
  - **Routen** (alle in der Gruppe `member`): `account.show` (`/konto`, Übersicht), `account.profile` (`/konto/profil`), `account.settings` (`/konto/einstellungen`).
  - **`AnonymizeMember::handle(User $user): void`:**
    - Nickname → `geloescht-{id}`, `email`, `password` und `remember_token` → null, `anonymized_at` = jetzt.
    - Profil und Avatar löschen, alle Rollen und `pending_roles` entfernen, alle Sessions des Benutzers beenden.
    - Löst `MemberAnonymized` aus. 2b und 2d hängen sich daran, um Beiträge, Nachrichten und Gästebuch zu behandeln.

**Regeln:**
- **Profil bearbeiten:** alle Textfelder aus Task 1 (Plain-Text, Längenlimits: kurze Felder 100, Hobbies und Motto 500), Geburtsdatum mit Sichtbarkeit und Anzeige, Wohnort mit Sichtbarkeit, Homepage nur http/https.
- **Avatar:** jpg, png, gif oder webp, höchstens 2 MB, über Medialibrary. Entfernen ist möglich.
- **Einstellungen:**
  - **E-Mail ändern:** mit aktuellem Passwort. Die neue Adresse wird erst nach Bestätigung des Links an sie aktiv; bis dahin gilt die alte. Ist die neue Adresse belegt, sieht es gleich aus wie bei freier Adresse, die Mail an den Inhaber nennt den Versuch.
  - **Passwort ändern:** mit aktuellem Passwort.
  - **Konto löschen:** mit Passwort und dem eingetippten Nickname als Bestätigung → `AnonymizeMember`, Abmelden, Meldung auf der Startseite.

- [ ] **Step 1: Failing Tests:**
  - Profil speichern, Sichtbarkeit wirkt auf das Profil aus Task 6.
  - Homepage `javascript:alert(1)` → Validierungsfehler.
  - Avatar mit 3 MB → Fehler; gültiges Bild → `getFirstMediaUrl('avatar','thumb')` gesetzt.
  - E-Mail ändern: alte Adresse bleibt aktiv bis zur Bestätigung; danach neu.
  - Konto löschen: falscher Nickname → nichts passiert. Korrekt → `anonymized_at` gesetzt, `email` null, Profil weg, ausgeloggt, `MemberAnonymized` ausgelöst (`Event::fake`), Login mit den alten Daten unmöglich.
- [ ] **Step 2:** Test → FAIL.
- [ ] **Step 3:** Implementieren.
- [ ] **Step 4:** Test → PASS. Browser: drei Kontoseiten hell und dunkel und auf 375 px, `assertAccessible()`. `timeout 600 ddev composer check`.
- [ ] **Step 5: Commit** – „Mitglieder: Profil und Konto bearbeiten, Konto löschen“

### Task 8: Mitglieder im Backend

**Files:**
- Create: `app/Filament/Resources/Members/…` (Resource, Pages, Schemas, Tables nach dem Muster der bestehenden Resources), `app/Policies/UserPolicy.php`
- Test: `tests/Feature/Filament/MemberResourceTest.php`

**Interfaces:**
- Consumes: `ReclaimAccountNotification` (Task 4), `AnonymizeMember` (Task 7).
- Produces: Filament-Resource „Mitglieder“, nur für die Rolle `admin`.

**Regeln:**
- **Liste:**
  - Spalten: Nickname, Status (neu, Altkonto offen, zurückgeholt, anonymisiert), letzter Login, Rang, Rollen, vorgemerkte Rollen.
  - Suche nach Nickname und E-Mail. Filter nach Status und „hat vorgemerkte Rollen“.
- **Bearbeiten:** E-Mail eines nicht zurückgeholten Kontos ändern. Rollen setzen; erlaubt sind `mitglied`, `moderator`, `admin` und die Redaktionsrollen.
- **Aktionen:**
  - „Link zum Zurückholen senden“ (nur Altkonto offen, mit E-Mail).
  - „Vorgemerkte Rollen bestätigen“: nur bei zurückgeholtem Konto, übernimmt `pending_roles` in echte Rollen und leert sie.
  - „Konto anonymisieren“ mit Bestätigung.
  - Jede Aktion wird über activitylog protokolliert.
- Nicht-Admins (z. B. Chefredaktion) sehen die Resource nicht.

- [ ] **Step 1: Failing Tests:**
  - Chefredaktion → 403.
  - Admin ändert die E-Mail eines Altkontos.
  - Rollen bestätigen bei nicht zurückgeholtem Konto → Aktion nicht sichtbar bzw. verweigert.
  - Bei zurückgeholtem Konto → `hasRole('moderator')`, `pending_roles` null.
  - Link senden → `ReclaimAccountNotification`.
  - Activitylog-Eintrag vorhanden.
- [ ] **Step 2:** Test → FAIL.
- [ ] **Step 3:** Implementieren.
- [ ] **Step 4:** Test → PASS. `timeout 600 ddev composer check`.
- [ ] **Step 5: Commit** – „Backend: Mitgliederverwaltung mit Freigabe alter Rollen“

### Task 9: Einladung der Altmitglieder (gesperrt)

**Files:**
- Create:
  - `app/Console/Commands/InviteLegacyMembers.php`
  - `database/migrations/2026_12_12_100200_create_member_invitations_table.php`
  - `app/Models/MemberInvitation.php`
- Modify: `config/stvc.php` (`community.invitations_enabled` => `env('STVC_INVITATIONS_ENABLED', false)`), `.env.example`, `README.md`
- Test: `tests/Feature/Members/InviteLegacyMembersTest.php`

**Interfaces:**
- Produces:
  - **Befehl:** `stvc:invite-legacy-members {--since-login-year=} {--limit=100} {--test=} {--dry-run}`.
  - **Tabelle `member_invitations`:** `user_id` unique, `sent_at`.

**Regeln:**
- **Empfänger:** nur nicht zurückgeholte Altkonten mit E-Mail, nicht anonymisiert, noch nicht eingeladen. Mit `--since-login-year=2010` nur Konten mit `last_login_at` ab dem 1.1.2010.
- `--dry-run` zählt nur und listet keine Adressen.
- `--test=<email>` schickt **eine** Einladung mit Beispiel-Nickname an diese Adresse, unabhängig vom Schalter, und protokolliert nichts.
- **Ohne `invitations_enabled=true`:** Jeder echte Versand bricht mit klarer Meldung und Exit-Code 1 ab.
- Versand in Stapeln von `--limit`. Die Mails gehen über die Queue. Jede gesendete Einladung landet in `member_invitations`. Ein zweiter Lauf schickt niemandem doppelt.
- **Mailinhalt:** `ReclaimAccountNotification` mit einem Token des Brokers `reclaim` (7 Tage gültig) und einem kurzen Text, was stvc.de heute ist. Der Text liegt als Blade-Markdown im Repo, ohne Personendaten.

- [ ] **Step 1: Failing Tests:**
  - Ohne Schalter: echter Versand → Exit 1, keine Notification.
  - `--dry-run` nennt die richtige Anzahl (Fixture: 3 passende, je 1 zurückgeholt, ohne E-Mail, anonymisiert, Login 2008 bei `--since-login-year=2010`).
  - `--test` sendet eine Mail, auch ohne Schalter.
  - Mit Schalter: 3 Mails, 3 Protokolleinträge; zweiter Lauf: 0.
  - `--limit=2` → 2, dann 1.
- [ ] **Step 2:** Test → FAIL.
- [ ] **Step 3:** Implementieren.
- [ ] **Step 4:** Test → PASS. `timeout 600 ddev composer check`.
- [ ] **Step 5: Commit** – „Einladung der Altmitglieder vorbereitet, Versand gesperrt“

### Task 10: Awards im Profil

**Files:**
- Create: `app/Models/Award.php`, Migrationen `awards` (key unique, name) und `award_user`, `app/Import/Importers/AwardImporter.php` (Key `awards`, in `ORDER` nach `members`)
- Modify: `resources/views/site/members/show.blade.php`, `app/Members/ProfilePresenter.php`, Fixtures
- Test: `tests/Feature/Import/AwardImportTest.php`, Ergänzung in `tests/Feature/Members/MemberProfileTest.php`

**Interfaces:**
- Produces: `Award` mit Medialibrary-Collection `image` (singleFile) und `User::awards(): BelongsToMany`.

**Regeln:**
- **Format des Altfelds `users.awards`** und Herkunft der 56 Grafiken (Ordner und Benennung) im Altcode nachlesen (`profil.php` und Umgebung). Im Report dokumentieren.
- **Import:**
  - Die Grafiken kommen als Medien an `Award`, nicht ins Repo.
  - Name aus dem Altcode, falls vorhanden, sonst aus dem Dateinamen.
  - Zuordnung zu den Mitgliedern; idempotent.
- Das Profil zeigt die Awards als Bildreihe mit Alt-Text = Name. Ohne Awards erscheint kein Bereich.

- [ ] **Step 1: Failing Tests:**
  - Fixture-Mitglied mit zwei Awards → zwei Zuordnungen, Bilder angehängt.
  - Zweiter Lauf → unverändert.
  - Profil zeigt beide mit Alt-Text.
  - Mitglied ohne Awards → kein Bereich.
- [ ] **Step 2:** Test → FAIL.
- [ ] **Step 3:** Implementieren.
- [ ] **Step 4:** Test → PASS. `timeout 600 ddev composer check`.
- [ ] **Step 5: Commit** – „Mitglieder: Awards aus der Altseite im Profil“

### Task 11: Abnahme mit echten Daten und Übergabe

**Files:**
- Create: `docs/superpowers/notes/2026-12-12-phase2a-uebergaben.md`
- Modify: `README.md` (Abschnitt „Community: Mitglieder“: Altdaten laden für `legacy_stvc`, Import, Einladungsversand, Freigabe alter Rollen)

- [ ] **Step 1:** Alte Community-Datenbank laden, falls nicht vorhanden: `ddev import-db --database=legacy_stvc --file=DATEN/legacy/mysql/stvc.sql`. Dann `.env` mit `LEGACY_COMMUNITY_DB_DATABASE=legacy_stvc`.
- [ ] **Step 2:** `timeout 900 ddev exec php artisan stvc:import --only=members,awards`, bzw. die tatsächliche Option des Befehls im Code nachlesen. Erwartet:
  - etwa 1'855 Konten (1'947 minus gelöschte minus Kollisionen);
  - Bericht mit Zahlen: übernommen, übersprungen, Dubletten-Adressen, ungültige Adressen, Avatare zugeordnet, vorgemerkte Rollen.
  - Danach einen zweiten Lauf: 0 geändert.
- [ ] **Step 3: Stichproben im Browser** (`https://stvc.ddev.site`), hell und dunkel und auf 375 px:
  - Mitgliederliste, Profil eines Altkontos (nicht zurückgeholt), Registrierung eines Testkontos (Mail im Log bzw. Mailpit), Konto zurückholen für ein Altkonto über Mailpit, Profil bearbeiten, Konto löschen beim Testkonto.
  - Keine Namen echter Mitglieder in der Notiz, nur Zahlen und Abläufe.
- [ ] **Step 4:** `timeout 900 ddev exec php artisan stvc:invite-legacy-members --dry-run --since-login-year=2010` → Anzahl notieren. Kein echter Versand.
- [ ] **Step 5:** Übergaben-Notiz für 2b–2d:
  - `LegacyNickname::resolve`, `MemberAnonymized`, die Community-Navigation in der Config, die Slots im Profil.
  - Bericht ohne Personendaten.
  - Offene Punkte und die Entscheidung über den Einladungsversand vor dem Livegang.
- [ ] **Step 6:** `timeout 600 ddev composer check` grün. **Commit** – „Abnahme Phase 2a mit echten Daten“.
