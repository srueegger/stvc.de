-- Alte Umfragen-Datenbank stvcumfragen (Verbindung legacy_polls). In Tests liegen die Tabellen
-- mit dem Praefix legacy_stvcumfragen_ in der Test-Datenbank. Spalten wie im Original, ohne Daten.
CREATE TABLE IF NOT EXISTS `legacy_stvcumfragen_umfragen` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nickname` varchar(20) DEFAULT NULL,
  `ziel_nickname` varchar(20) DEFAULT NULL,
  `forum_thema_id` int(11) NOT NULL DEFAULT 0,
  `titel` varchar(255) DEFAULT NULL,
  `optionenanzahl` int(11) DEFAULT 0,
  `teilnahmen` int(11) DEFAULT 0,
  `offenlegung` int(11) DEFAULT 0,
  `zeit` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `legacy_stvcumfragen_optionen` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `umfrage_id` int(11) DEFAULT NULL,
  `bezeichnung` varchar(255) DEFAULT NULL,
  `zustimmungen` int(11) DEFAULT 0,
  `mehrheitsentscheidung` char(1) DEFAULT '0',
  PRIMARY KEY (`id`),
  KEY `umfrage_id` (`umfrage_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `legacy_stvcumfragen_abstimmungen` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `umfrage_id` int(11) DEFAULT NULL,
  `optionen_id` int(11) DEFAULT NULL,
  `nickname` varchar(20) DEFAULT NULL,
  `zeit` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `umfrage_id` (`umfrage_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `legacy_stvcumfragen_kommentare` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `umfrage_id` int(11) DEFAULT NULL,
  `nickname` varchar(20) DEFAULT NULL,
  `kommentar` varchar(255) DEFAULT NULL,
  `zeit` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `umfrage_id` (`umfrage_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
