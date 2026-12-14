-- Strukturabbild der Alttabellen (nur Struktur, keine Daten).
-- Personenbezogene Spalten (passwort, emailadresse, emailpraefix, email, ip) fehlen bewusst.

CREATE TABLE IF NOT EXISTS `serien` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `titel` varchar(100) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `episoden` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `serien_id` smallint(6) DEFAULT NULL,
  `staffelnummer` smallint(6) DEFAULT NULL,
  `episodennummer` mediumint(9) DEFAULT NULL,
  `titel` varchar(100) DEFAULT NULL,
  `kurzinhalt` text DEFAULT NULL,
  `erstausstrahlung_deutsch` varchar(10) DEFAULT NULL,
  `erstausstrahlung_us` varchar(10) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `rubriken` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `bereiche_id` int(11) DEFAULT NULL,
  `titel` varchar(50) DEFAULT NULL,
  `ordnername` varchar(50) DEFAULT NULL,
  `erklaerung` text DEFAULT NULL,
  `dateinamepraefix` varchar(20) DEFAULT NULL,
  `darstellungsform` varchar(10) DEFAULT NULL,
  `verbindung_zu_rubriken_id` smallint(6) NOT NULL DEFAULT 0,
  `strukturen_id` char(2) DEFAULT NULL,
  `serien_id` smallint(6) DEFAULT NULL,
  `unterteilungen_sortierfolge` varchar(4) DEFAULT NULL,
  `uebersicht_sortierfolge` varchar(4) DEFAULT NULL,
  `eintraege_pro_seite` char(2) DEFAULT NULL,
  `vorschaubilder` char(1) DEFAULT NULL,
  `unterteilung_letzteupdates` char(1) DEFAULT NULL,
  `einzelneseite` char(1) DEFAULT NULL,
  `editierbar` char(1) DEFAULT NULL,
  `letzterartikelindex` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `rubriken_unterteilungen` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `rubriken_id` smallint(6) DEFAULT NULL,
  `unterteilung_id` smallint(6) DEFAULT NULL,
  `titel` varchar(50) DEFAULT NULL,
  `dateiname` varchar(100) DEFAULT NULL,
  `uebersicht_sortierfolge` varchar(4) DEFAULT NULL,
  `strukturen_id` smallint(6) DEFAULT NULL,
  `gruppierung` char(1) DEFAULT NULL,
  `gruppen_id` mediumint(9) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `struktur_3` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `rubriken_id` smallint(6) DEFAULT NULL,
  `episodennummer` mediumint(9) DEFAULT NULL,
  `unterteilung_id` smallint(6) DEFAULT NULL,
  `inhalt` text DEFAULT NULL,
  `kritik` text DEFAULT NULL,
  `fazit` text DEFAULT NULL,
  `note` smallint(6) DEFAULT NULL,
  `originaltitel` varchar(150) DEFAULT NULL,
  `regie` varchar(50) DEFAULT NULL,
  `story` varchar(255) DEFAULT NULL,
  `drehbuch` varchar(255) DEFAULT NULL,
  `gaststars` text DEFAULT NULL,
  `letzteaktualisierung` int(11) DEFAULT NULL,
  `letzteaktualisierung_redakteur_id` mediumint(9) DEFAULT NULL,
  `erstellungsdatum` int(11) DEFAULT NULL,
  `redakteur_id` mediumint(9) DEFAULT NULL,
  `redakteur_id_zusatz` mediumint(9) NOT NULL DEFAULT 0,
  `kommentare_erlauben` char(1) NOT NULL DEFAULT '1',
  `aufrufe` int(11) NOT NULL DEFAULT 0,
  `aktiv` char(1) NOT NULL DEFAULT '1',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `struktur_8` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `rubriken_id` smallint(6) DEFAULT NULL,
  `unterteilung_id` smallint(6) DEFAULT NULL,
  `reihenfolge` mediumint(9) DEFAULT 0,
  `episodennummer` mediumint(9) DEFAULT NULL,
  `zuschauer3` decimal(3,2) DEFAULT NULL,
  `marktanteil3` decimal(3,2) DEFAULT NULL,
  `zuschauer1449` decimal(3,2) DEFAULT NULL,
  `marktanteil1449` decimal(3,2) DEFAULT NULL,
  `ausstrahlungsdatum` varchar(10) DEFAULT NULL,
  `zusatzbemerkung` varchar(255) DEFAULT NULL,
  `mitteilung` text DEFAULT NULL,
  `letzteaktualisierung` int(11) DEFAULT NULL,
  `letzteaktualisierung_redakteur_id` mediumint(9) DEFAULT NULL,
  `erstellungsdatum` int(11) DEFAULT NULL,
  `redakteur_id` mediumint(9) DEFAULT NULL,
  `aktiv` char(1) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `struktur_9` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `rubriken_id` smallint(6) DEFAULT NULL,
  `unterteilung_id` smallint(6) DEFAULT NULL,
  `reihenfolge` mediumint(9) DEFAULT NULL,
  `episodennummer` mediumint(9) DEFAULT NULL,
  `nationalrating` decimal(3,2) DEFAULT NULL,
  `nationalratingshare` smallint(6) DEFAULT NULL,
  `rank` mediumint(9) DEFAULT NULL,
  `viewers` decimal(3,2) DEFAULT NULL,
  `overnightrating` decimal(3,2) DEFAULT NULL,
  `overnightratingshare` smallint(6) DEFAULT NULL,
  `ausstrahlungsdatum` varchar(10) DEFAULT NULL,
  `zusatzbemerkung` varchar(255) DEFAULT NULL,
  `mitteilung` text DEFAULT NULL,
  `letzteaktualisierung` int(11) DEFAULT NULL,
  `letzteaktualisierung_redakteur_id` mediumint(9) DEFAULT NULL,
  `erstellungsdatum` int(11) DEFAULT NULL,
  `redakteur_id` mediumint(9) DEFAULT NULL,
  `aktiv` char(1) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `struktur_15` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `rubriken_id` smallint(6) DEFAULT NULL,
  `unterteilung_id` smallint(6) DEFAULT NULL,
  `episodennummer` mediumint(9) DEFAULT NULL,
  `letzteaktualisierung` int(11) DEFAULT NULL,
  `letzteaktualisierung_redakteur_id` mediumint(9) DEFAULT NULL,
  `erstellungsdatum` int(11) DEFAULT NULL,
  `redakteur_id` mediumint(9) DEFAULT NULL,
  `aktiv` char(1) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `struktur_14` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `rubriken_id` smallint(6) DEFAULT NULL,
  `unterteilung_id` smallint(6) DEFAULT NULL,
  `episodennummer` mediumint(9) DEFAULT NULL,
  `titel` varchar(100) DEFAULT NULL,
  `beschreibung` text DEFAULT NULL,
  `mitschrift` text DEFAULT NULL,
  `letzteaktualisierung` int(11) DEFAULT NULL,
  `letzteaktualisierung_redakteur_id` mediumint(9) DEFAULT NULL,
  `erstellungsdatum` int(11) DEFAULT NULL,
  `redakteur_id` mediumint(9) DEFAULT NULL,
  `aktiv` char(1) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `struktur_7` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `rubriken_id` smallint(6) DEFAULT NULL,
  `unterteilung_id` smallint(6) DEFAULT NULL,
  `reihenfolge` mediumint(9) DEFAULT NULL,
  `charaktername` varchar(100) DEFAULT NULL,
  `schauspielername` varchar(100) DEFAULT NULL,
  `vorschautext` text DEFAULT NULL,
  `biografie_charakter` text DEFAULT NULL,
  `biografie_schauspieler` text DEFAULT NULL,
  `charakter_geburtsdatum` varchar(10) DEFAULT NULL,
  `charakter_geburtsort` varchar(50) DEFAULT NULL,
  `charakter_rang` varchar(20) DEFAULT NULL,
  `charakter_familienstand` varchar(50) DEFAULT NULL,
  `schauspieler_geburtsdatum` varchar(10) DEFAULT NULL,
  `schauspieler_geburtsort` varchar(50) DEFAULT NULL,
  `schauspieler_familienstand` varchar(50) NOT NULL DEFAULT '',
  `letzteaktualisierung` int(11) DEFAULT NULL,
  `letzteaktualisierung_redakteur_id` mediumint(9) DEFAULT NULL,
  `erstellungsdatum` int(11) DEFAULT NULL,
  `redakteur_id` mediumint(9) DEFAULT NULL,
  `kommentare_erlauben` char(1) NOT NULL DEFAULT '1',
  `aufrufe` int(11) NOT NULL DEFAULT 0,
  `aktiv` char(1) NOT NULL DEFAULT '1',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `struktur_19` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `rubriken_id` smallint(6) DEFAULT NULL,
  `unterteilung_id` smallint(6) DEFAULT NULL,
  `reihenfolge` smallint(6) NOT NULL DEFAULT 0,
  `bezeichnung` text DEFAULT NULL,
  `letzteaktualisierung` int(11) DEFAULT NULL,
  `letzteaktualisierung_redakteur_id` mediumint(9) DEFAULT NULL,
  `erstellungsdatum` int(11) DEFAULT NULL,
  `redakteur_id` mediumint(9) DEFAULT NULL,
  `aktiv` char(1) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `struktur_20` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `rubriken_id` smallint(6) DEFAULT NULL,
  `unterteilung_id` smallint(6) NOT NULL DEFAULT 0,
  `bezeichnung` text DEFAULT NULL,
  `letzteaktualisierung` int(11) DEFAULT NULL,
  `letzteaktualisierung_redakteur_id` mediumint(9) DEFAULT NULL,
  `erstellungsdatum` int(11) DEFAULT NULL,
  `redakteur_id` mediumint(9) DEFAULT NULL,
  `aktiv` char(1) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `struktur_21` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `rubriken_id` smallint(6) DEFAULT NULL,
  `unterteilung_id` smallint(6) NOT NULL DEFAULT 0,
  `bezeichnung` text DEFAULT NULL,
  `beschreibung` text DEFAULT NULL,
  `seitenerstellen` char(1) NOT NULL DEFAULT '0',
  `letzteaktualisierung` int(11) DEFAULT NULL,
  `letzteaktualisierung_redakteur_id` mediumint(9) DEFAULT NULL,
  `erstellungsdatum` int(11) DEFAULT NULL,
  `redakteur_id` mediumint(9) DEFAULT NULL,
  `aktiv` char(1) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `redakteure` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `vorname` varchar(20) DEFAULT NULL,
  `nachname` varchar(20) DEFAULT NULL,
  `posten_id` char(1) DEFAULT NULL,
  `xhtml` char(1) DEFAULT NULL,
  `kuerzel` varchar(4) DEFAULT NULL,
  `einstellungsdatum` varchar(10) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `struktur_17` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `rubriken_id` smallint(6) DEFAULT NULL,
  `unterteilung_id` smallint(6) DEFAULT NULL,
  `schlagtitel` varchar(255) DEFAULT NULL,
  `titel` varchar(255) DEFAULT NULL,
  `einleitung` text DEFAULT NULL,
  `inhalt` text DEFAULT NULL,
  `quellenauswahl` smallint(6) DEFAULT NULL,
  `quellenname` varchar(255) DEFAULT NULL,
  `quellenurl` text DEFAULT NULL,
  `suchwort` varchar(255) DEFAULT NULL,
  `titelbildindex` varchar(20) DEFAULT NULL,
  `specials_id` smallint(6) NOT NULL DEFAULT 0,
  `specials_beschreibung` varchar(255) DEFAULT NULL,
  `specials_link` varchar(255) DEFAULT NULL,
  `letzteaktualisierung` int(11) DEFAULT NULL,
  `letzteaktualisierung_redakteur_id` mediumint(9) DEFAULT NULL,
  `erstellungsdatum` int(11) DEFAULT NULL,
  `redakteur_id` mediumint(9) DEFAULT NULL,
  `kommentare_erlauben` char(1) NOT NULL DEFAULT '1',
  `aufrufe` int(11) NOT NULL DEFAULT 0,
  `aktiv` char(1) NOT NULL DEFAULT '1',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `struktur_5` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `rubriken_id` smallint(6) DEFAULT NULL,
  `unterteilung_id` smallint(6) DEFAULT NULL,
  `titel` varchar(255) DEFAULT NULL,
  `einleitung` text DEFAULT NULL,
  `inhalt` longtext DEFAULT NULL,
  `letzteaktualisierung` int(11) DEFAULT NULL,
  `letzteaktualisierung_redakteur_id` mediumint(9) DEFAULT NULL,
  `erstellungsdatum` int(11) DEFAULT NULL,
  `redakteur_id` mediumint(9) DEFAULT NULL,
  `kommentare_erlauben` char(1) NOT NULL DEFAULT '1',
  `aufrufe` int(11) NOT NULL DEFAULT 0,
  `aktiv` char(1) NOT NULL DEFAULT '1',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `struktur_6` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `artikelserien_id` mediumint(9) DEFAULT NULL,
  `teilnummer` mediumint(9) DEFAULT NULL,
  `titel` varchar(255) DEFAULT NULL,
  `einleitung` text DEFAULT NULL,
  `inhalt` text DEFAULT NULL,
  `letzteaktualisierung` int(11) DEFAULT NULL,
  `letzteaktualisierung_redakteur_id` mediumint(9) DEFAULT NULL,
  `erstellungsdatum` int(11) DEFAULT NULL,
  `redakteur_id` mediumint(9) DEFAULT NULL,
  `redakteur_id_zusatz` mediumint(9) NOT NULL DEFAULT 0,
  `kommentare_erlauben` char(1) NOT NULL DEFAULT '1',
  `aufrufe` int(11) NOT NULL DEFAULT 0,
  `aktiv` char(1) NOT NULL DEFAULT '1',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `artikelserien` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `rubriken_id` smallint(6) DEFAULT NULL,
  `unterteilung_id` smallint(6) DEFAULT NULL,
  `titel` varchar(255) DEFAULT NULL,
  `folgenanzahl` mediumint(9) DEFAULT NULL,
  `letzteaktualisierung` int(11) DEFAULT NULL,
  `letzteaktualisierung_redakteur_id` mediumint(9) DEFAULT NULL,
  `erstellungsdatum` int(11) DEFAULT NULL,
  `redakteur_id` mediumint(9) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `struktur_2` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `rubriken_id` smallint(6) DEFAULT NULL,
  `unterteilung_id` smallint(6) DEFAULT NULL,
  `bandnummer` smallint(6) DEFAULT NULL,
  `titel` varchar(255) DEFAULT NULL,
  `vorschautext` text DEFAULT NULL,
  `inhalt` text DEFAULT NULL,
  `kritik` text DEFAULT NULL,
  `verlag` varchar(50) DEFAULT NULL,
  `isbn` varchar(20) DEFAULT NULL,
  `seitenanzahl` mediumint(9) DEFAULT NULL,
  `preis` decimal(3,2) DEFAULT NULL,
  `letzteaktualisierung` int(11) DEFAULT NULL,
  `letzteaktualisierung_redakteur_id` mediumint(9) DEFAULT NULL,
  `erstellungsdatum` int(11) DEFAULT NULL,
  `redakteur_id` mediumint(9) DEFAULT NULL,
  `kommentare_erlauben` char(1) NOT NULL DEFAULT '1',
  `aufrufe` int(11) NOT NULL DEFAULT 0,
  `aktiv` char(1) NOT NULL DEFAULT '1',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `struktur_4` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `rubriken_id` smallint(6) DEFAULT NULL,
  `unterteilung_id` smallint(6) DEFAULT NULL,
  `titel` varchar(255) DEFAULT NULL,
  `vorschautext` text DEFAULT NULL,
  `inhalt` text DEFAULT NULL,
  `kritik` text DEFAULT NULL,
  `fazit` text DEFAULT NULL,
  `note` smallint(6) DEFAULT NULL,
  `action` smallint(6) DEFAULT NULL,
  `spannung` smallint(6) DEFAULT NULL,
  `humor` smallint(6) DEFAULT NULL,
  `erotik` smallint(6) DEFAULT NULL,
  `anspruch` smallint(6) DEFAULT NULL,
  `regie` varchar(50) DEFAULT NULL,
  `darsteller` text DEFAULT NULL,
  `originaltitel` varchar(100) DEFAULT NULL,
  `land` varchar(100) DEFAULT NULL,
  `spielzeit` mediumint(9) DEFAULT NULL,
  `jahr` mediumint(9) DEFAULT NULL,
  `letzteaktualisierung` int(11) DEFAULT NULL,
  `letzteaktualisierung_redakteur_id` mediumint(9) DEFAULT NULL,
  `erstellungsdatum` int(11) DEFAULT NULL,
  `redakteur_id` mediumint(9) DEFAULT NULL,
  `kommentare_erlauben` char(1) NOT NULL DEFAULT '1',
  `aufrufe` int(11) NOT NULL DEFAULT 0,
  `aktiv` char(1) NOT NULL DEFAULT '1',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `struktur_13` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `artikelserien_id` mediumint(9) DEFAULT NULL,
  `titel` varchar(255) DEFAULT NULL,
  `vorschautext` text DEFAULT NULL,
  `beschreibung` text DEFAULT NULL,
  `kritik` text DEFAULT NULL,
  `fazit` text DEFAULT NULL,
  `note` smallint(6) DEFAULT NULL,
  `grafik` smallint(6) DEFAULT NULL,
  `sound` smallint(6) DEFAULT NULL,
  `bedienung` smallint(6) DEFAULT NULL,
  `spieltiefe` smallint(6) DEFAULT NULL,
  `multiplayer` smallint(6) DEFAULT NULL,
  `genre` varchar(20) DEFAULT NULL,
  `entwickler` varchar(50) DEFAULT NULL,
  `publisher` varchar(50) DEFAULT NULL,
  `umfang` varchar(255) DEFAULT NULL,
  `mindeste_hardware` varchar(255) DEFAULT NULL,
  `empfohlene_hardware` varchar(255) DEFAULT NULL,
  `releasetermin` varchar(10) DEFAULT NULL,
  `offiziellewebsite` varchar(255) DEFAULT NULL,
  `letzteaktualisierung` int(11) DEFAULT NULL,
  `letzteaktualisierung_redakteur_id` mediumint(9) DEFAULT NULL,
  `erstellungsdatum` int(11) DEFAULT NULL,
  `redakteur_id` mediumint(9) DEFAULT NULL,
  `kommentare_erlauben` char(1) NOT NULL DEFAULT '1',
  `aufrufe` int(11) NOT NULL DEFAULT 0,
  `aktiv` char(1) NOT NULL DEFAULT '1',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `struktur_11` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `rubriken_id` smallint(6) DEFAULT NULL,
  `unterteilung_id` smallint(6) NOT NULL DEFAULT 0,
  `titel` varchar(255) DEFAULT NULL,
  `inhalt_teil1` text DEFAULT NULL,
  `zutatenliste` text DEFAULT NULL,
  `inhalt_teil2` text DEFAULT NULL,
  `letzteaktualisierung` int(11) DEFAULT NULL,
  `letzteaktualisierung_redakteur_id` mediumint(9) DEFAULT NULL,
  `erstellungsdatum` int(11) DEFAULT NULL,
  `redakteur_id` mediumint(9) DEFAULT NULL,
  `redakteur_id_zusatz` mediumint(9) NOT NULL DEFAULT 0,
  `kommentare_erlauben` char(1) NOT NULL DEFAULT '1',
  `aufrufe` int(11) NOT NULL DEFAULT 0,
  `aktiv` char(1) NOT NULL DEFAULT '1',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `artikelkommentare` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `rubriken_id` smallint(6) DEFAULT NULL,
  `unterteilung_id` smallint(6) DEFAULT NULL,
  `artikelindex` int(11) DEFAULT NULL,
  `benutzername` varchar(20) DEFAULT NULL,
  `email` varchar(255) DEFAULT NULL,
  `kommentar` text DEFAULT NULL,
  `ip` varchar(16) DEFAULT NULL,
  `angemeldet` char(1) NOT NULL DEFAULT '',
  `erstellungsdatum` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `mediakommentare` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `rubriken_id` smallint(6) DEFAULT NULL,
  `unterteilung_id` smallint(6) DEFAULT NULL,
  `artikelindex` int(11) DEFAULT NULL,
  `medianummer` smallint(6) DEFAULT NULL,
  `kommentar` text DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `bereiche` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `titel` varchar(20) DEFAULT NULL,
  `ordnername` varchar(20) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `newsquellen` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `quellenname` varchar(255) DEFAULT NULL,
  `quellenurl` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Alte Community-Datenbank (Verbindung legacy_community). In Tests liegen die Tabellen
-- mit dem Praefix legacy_stvc_ in der Test-Datenbank, weil `users` sonst mit der
-- eigenen Tabelle kollidiert. Hier fehlen personenbezogene Spalten nicht: der
-- MemberImporter muss beweisen, dass er passwort, ip, groesse usw. nicht uebernimmt.
-- alter_angabe ist im Original NOT NULL DEFAULT '0000-00-00' (im Strict-Modus nicht anlegbar).
CREATE TABLE IF NOT EXISTS `legacy_stvc_users` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nickname` varchar(20) DEFAULT NULL,
  `passwort` varchar(255) NOT NULL DEFAULT '',
  `original_passwort` varchar(255) DEFAULT NULL,
  `geschlecht` varchar(15) NOT NULL DEFAULT 'keingeschlecht',
  `alter_angabe` date DEFAULT NULL,
  `wohnort` varchar(50) DEFAULT NULL,
  `email` varchar(100) DEFAULT NULL,
  `hobbies` varchar(255) DEFAULT NULL,
  `serie` varchar(40) DEFAULT NULL,
  `film` varchar(50) DEFAULT NULL,
  `charakter` varchar(50) DEFAULT NULL,
  `bild` varchar(30) DEFAULT NULL,
  `musik` varchar(30) DEFAULT NULL,
  `musikangabe` varchar(255) DEFAULT NULL,
  `homepage` varchar(200) DEFAULT 'http%3A%2F%2Fwww.voyager-center.de%2Findex.stvc',
  `homepagename` varchar(100) DEFAULT 'STVC',
  `motto` text DEFAULT NULL,
  `punkte` int(11) NOT NULL DEFAULT 0,
  `familiepunkte` int(11) NOT NULL DEFAULT 0,
  `leistungspunkte` smallint(6) NOT NULL DEFAULT 0,
  `charakterpunkte` int(11) NOT NULL DEFAULT 0,
  `rang` varchar(20) DEFAULT NULL,
  `zeit` int(11) NOT NULL DEFAULT 0,
  `ip` varchar(16) DEFAULT NULL,
  `administration` char(1) NOT NULL DEFAULT '0',
  `chatmoderation` char(1) NOT NULL DEFAULT '0',
  `forummoderation` char(1) NOT NULL DEFAULT '0',
  `lottozahlen` varchar(30) DEFAULT NULL,
  `letzterlogin` int(11) NOT NULL DEFAULT 0,
  `aktivitaetsquote` float DEFAULT NULL,
  `trekcards` varchar(100) DEFAULT NULL,
  `groesse` mediumint(9) NOT NULL DEFAULT 0,
  `gewicht` mediumint(9) NOT NULL DEFAULT 0,
  `bmi` float NOT NULL DEFAULT 0,
  `bonuspunkte` int(11) NOT NULL DEFAULT 0,
  `awards` varchar(200) DEFAULT NULL,
  `reset_token` varchar(64) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `nickname` (`nickname`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `legacy_stvc_users_geloescht` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nickname` varchar(20) DEFAULT NULL,
  `grund` varchar(255) DEFAULT NULL,
  `zusatzangaben` varchar(255) DEFAULT NULL,
  `zeit` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Verwarnungen der alten Community (Spalten wie im Original, DATEN/legacy/mysql/stvc.sql).
CREATE TABLE IF NOT EXISTS `legacy_stvc_users_delikte` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nickname` varchar(20) DEFAULT NULL,
  `stufe` smallint(6) NOT NULL DEFAULT 0,
  `begruendung` varchar(255) DEFAULT NULL,
  `gueltig` char(1) DEFAULT NULL,
  `zeit` int(11) NOT NULL DEFAULT 0,
  `moderator` varchar(20) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `nickname` (`nickname`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Alte Forum-Datenbank stvcforum (Verbindung legacy_forum). In Tests liegen die Tabellen
-- mit dem Praefix legacy_stvcforum_ in der Test-Datenbank. Spalten wie im Original
-- (DATEN/legacy/mysql/stvcforum.sql), Engine und Zeichensatz wie die uebrigen Fixtures.
CREATE TABLE IF NOT EXISTS `legacy_stvcforum_kategorien` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `reihenfolge` int(11) DEFAULT NULL,
  `kategoriename` varchar(50) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `reihenfolge` (`reihenfolge`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `legacy_stvcforum_foren` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `reihenfolge` int(11) DEFAULT NULL,
  `kategorie_id` int(11) DEFAULT NULL,
  `titel` varchar(255) NOT NULL DEFAULT '0',
  `beschreibung` varchar(255) NOT NULL DEFAULT '',
  `themenanzahl` int(11) DEFAULT 0,
  `beitragsanzahl` int(11) DEFAULT 0,
  `letzterbeitraguser` varchar(20) DEFAULT NULL,
  `letzterbeitragzeit` int(11) DEFAULT NULL,
  `moderatoren` varchar(255) DEFAULT NULL,
  `umfragen_erlauben` char(1) DEFAULT '0',
  `exklusiv` char(1) DEFAULT '0',
  `spezial` varchar(20) DEFAULT NULL,
  `letzterthemaid` int(11) DEFAULT 0,
  `letzterbeitragid` int(11) DEFAULT 0,
  `letztethemaseite` mediumint(9) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `kategorie_id` (`kategorie_id`),
  KEY `reihenfolge` (`reihenfolge`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `legacy_stvcforum_themen` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `forum_id` int(11) DEFAULT NULL,
  `titel` varchar(255) DEFAULT NULL,
  `beschreibung` varchar(255) DEFAULT NULL,
  `autor` varchar(20) DEFAULT NULL,
  `antworten` int(11) DEFAULT 0,
  `aufrufe` int(11) DEFAULT 0,
  `bewertungen` text DEFAULT NULL,
  `punkteproeintrag` mediumint(9) NOT NULL DEFAULT -1,
  `erstellungszeit` int(11) NOT NULL DEFAULT 0,
  `letzterbeitraguser` varchar(20) DEFAULT NULL,
  `letzterbeitragzeit` int(11) DEFAULT NULL,
  `aktiv` int(11) DEFAULT NULL,
  `wichtig` int(11) DEFAULT NULL,
  `umfrageoptionen` smallint(6) DEFAULT 0,
  `letzterbeitragid` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `forum_id` (`forum_id`),
  KEY `letzterbeitragid` (`letzterbeitragid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `legacy_stvcforum_beitraege` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `thema_id` int(11) DEFAULT NULL,
  `autor` varchar(20) DEFAULT NULL,
  `betreff` varchar(255) DEFAULT NULL,
  `beitrag` text DEFAULT NULL,
  `zeit` int(11) DEFAULT NULL,
  `editieren` int(11) DEFAULT NULL,
  `ersterbeitrag` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `zeit` (`zeit`),
  KEY `thema_id` (`thema_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `legacy_stvcforum_status` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nickname` varchar(20) DEFAULT NULL,
  `statustyp` char(1) DEFAULT NULL,
  `statuswert` int(11) NOT NULL DEFAULT 0,
  `zusatzangaben` int(11) DEFAULT NULL,
  `zeit` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `statustyp` (`statustyp`),
  KEY `statuswert` (`statuswert`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Freunde, Bewertungen und Punktestatistiken der alten Community (stvc), Spalten wie im Original.
CREATE TABLE IF NOT EXISTS `legacy_stvc_freunde` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nickname` varchar(20) DEFAULT NULL,
  `freund` varchar(20) DEFAULT NULL,
  `stufe` int(11) DEFAULT NULL,
  `zeit` int(11) DEFAULT NULL,
  `zustimmung` int(11) DEFAULT NULL,
  `letzteaenderungen` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `nickname` (`nickname`),
  KEY `freund` (`freund`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `legacy_stvc_bewertungen` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nickname` varchar(20) DEFAULT NULL,
  `autor` varchar(20) DEFAULT NULL,
  `meinung` text DEFAULT NULL,
  `punkte` int(11) DEFAULT NULL,
  `zeit` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `legacy_stvc_punktestatistiken` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nickname` varchar(20) NOT NULL DEFAULT '0',
  `kalenderwoche` smallint(6) NOT NULL DEFAULT 0,
  `k_punkte` int(11) NOT NULL DEFAULT 0,
  `punkte_vorwoche` int(11) NOT NULL DEFAULT 0,
  `monat` smallint(6) NOT NULL DEFAULT 0,
  `m_punkte` int(11) NOT NULL DEFAULT 0,
  `punkte_vormonat` int(11) NOT NULL DEFAULT 0,
  `jahr` int(11) NOT NULL DEFAULT 0,
  `j_punkte` int(11) NOT NULL DEFAULT 0,
  `punkte_vorjahr` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `nickname` (`nickname`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
