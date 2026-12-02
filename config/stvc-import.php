<?php

/*
 * Abbildung der alten STVC-Welt auf das neue Modell (nur Daten, keine Logik).
 * Wird von den Importern unter app/Import gelesen.
 */

return [
    // serien.id (alt) => Serie im neuen Modell
    'series' => [
        1 => ['universe' => 'star-trek', 'short_title' => 'VOY', 'type' => 'series', 'sort' => 1, 'year_start' => 1995, 'year_end' => 2001],
        2 => ['universe' => 'star-trek', 'short_title' => 'TOS', 'type' => 'series', 'sort' => 2, 'year_start' => 1966, 'year_end' => 1969],
        3 => ['universe' => 'star-trek', 'short_title' => 'TNG', 'type' => 'series', 'sort' => 3, 'year_start' => 1987, 'year_end' => 1994],
        4 => ['universe' => 'star-trek', 'short_title' => 'DS9', 'type' => 'series', 'sort' => 4, 'year_start' => 1993, 'year_end' => 1999],
        5 => ['universe' => 'star-trek', 'short_title' => 'ENT', 'type' => 'series', 'sort' => 5, 'year_start' => 2001, 'year_end' => 2005],
        6 => ['universe' => 'weitere-sci-fi', 'short_title' => 'FAR', 'type' => 'series', 'sort' => 6, 'year_start' => 1999, 'year_end' => 2003],
        7 => ['universe' => 'star-trek', 'short_title' => 'Filme', 'type' => 'film_series', 'sort' => 7, 'year_start' => 1979, 'year_end' => null],
    ],

    // rubriken.id (alt) => serien.id (alt)
    'rubric_series' => [
        20 => 1, 21 => 1, 23 => 1, 24 => 1, 25 => 1, 26 => 1, 27 => 1, 46 => 1, 47 => 1,
        28 => 5, 29 => 5, 31 => 5, 32 => 5, 48 => 5, 49 => 5, 55 => 5,
        43 => 3,
        45 => 2,
        52 => 6,
        54 => 4,
        57 => 7,
    ],

    // Altskala von struktur_3/4/13.note: Notenpunkte 0-15 wie in der gymnasialen Oberstufe
    // (alt: redaktionssystem/funktionen_darstellung.inc.php schulnote(): 15 = "1+", 14 = "1",
    // ..., 1 = "5-", 0 = "6"). -1 und NULL heissen "keine Note". Umrechnung linear auf 0-10,
    // gerundet auf 0.5 (LegacyRubrics::rating).
    'rating_scale' => ['min' => 0, 'max' => 15, 'none' => [-1]],

    // struktur_17.unterteilung_id (alt, Rubrik 9 "News") => Typ und Tag des neuen Artikels.
    // 5 = Kolumne, 7 = Special; alle anderen sind News mit dem Titel der Unterteilung als Tag.
    'news_subdivisions' => [
        1 => ['type' => 'news', 'tag' => 'Star Trek'],
        2 => ['type' => 'news', 'tag' => 'Sciencefiction'],
        3 => ['type' => 'news', 'tag' => 'Wissenschaft'],
        4 => ['type' => 'news', 'tag' => 'STVC Intern'],
        5 => ['type' => 'focus', 'tag' => null],
        6 => ['type' => 'news', 'tag' => 'Allgemein'],
        7 => ['type' => 'special', 'tag' => null],
    ],

    // Titel einer Unterteilung (dekodiert) => serien.id (alt), fuer den Serienbezug von Artikeln
    'subdivision_series' => [
        'Voyager' => 1,
        'Raumschiff Voyager' => 1,
        'Raumschiff Enterprise' => 2,
        'Das nächste Jahrhundert' => 3,
        'Deep Space Nine' => 4,
        'Enterprise' => 5,
        '"Star Trek"-Filme' => 7,
    ],

    // Schluessel => Slug der ArchiveSection (fehlende Sections legt der Import per firstOrCreate an)
    'archive_sections' => [
        'technikcenter' => 'technikcenter',
        'jahresrueckblicke' => 'jahresrueckblicke',
        'kochrezepte' => 'kochrezepte',
        'stvc-geschichte' => 'stvc-geschichte',
        'newsletter-archiv' => 'newsletter-archiv',
    ],

    // mediakommentare sind im Altsystem Bildunterschriften (ohne Autor, ohne Datum, medianummer 0 = Titelbild),
    // keine Leserkommentare; MediaImporter uebernimmt sie als Bildtexte. true = zusaetzlich als versteckte
    // "Gast"-Kommentare am Artikel bzw. an der Episode importieren.
    'import_media_comments' => false,

    // Weiterleitungsziele (RedirectImporter). Zielangaben: "overview:<home|series|magazine|archive|community|imprint>",
    // "series:<serien.id alt>", "magazine:<ArticleType>" (/magazin/<typ>), "archive:<Schluessel aus archive_sections>".

    // ressorts.stvc|php?ressortnummer=N (ressortnummer = bereiche.id alt)
    'ressort_redirects' => [
        1 => 'overview:home',
        2 => 'overview:magazine',
        3 => 'overview:magazine',
        4 => 'overview:archive',
        5 => 'overview:home',
        6 => 'series:1',
        7 => 'series:5',
        8 => 'overview:series',
        9 => 'overview:community',
        10 => 'overview:home',
        11 => 'overview:imprint',
    ],

    // rubriken.stvc|php?rubriknummer=N (rubriken.id alt); fehlende Rubriken fuehren auf das Ziel ihres Bereichs
    // (ressort_redirects[bereiche_id]).
    'rubric_redirects' => [
        // Artikel: Kolumnen-Special, Focuses, Focusserien, Rezensionen, News, altes Newsarchiv, Spiele (Rezensionen)
        4 => 'magazine:focus', 5 => 'magazine:focus', 6 => 'magazine:focus',
        7 => 'magazine:review', 8 => 'magazine:review', 11 => 'magazine:review',
        9 => 'magazine:news', 10 => 'magazine:news',
        // Dossiers
        12 => 'archive:technikcenter', 13 => 'archive:kochrezepte', 14 => 'archive:jahresrueckblicke',
        // Episodenguides, Infos & Facts und Serien-Startrubriken
        20 => 'series:1', 21 => 'series:1',
        28 => 'series:5', 29 => 'series:5',
        33 => 'series:3', 42 => 'series:3', 43 => 'series:3',
        34 => 'series:2', 44 => 'series:2', 45 => 'series:2',
        35 => 'series:6', 51 => 'series:6', 52 => 'series:6',
        53 => 'series:4', 54 => 'series:4',
        56 => 'series:7', 57 => 'series:7',
        // Quoten (VOY/ENT), Promo-Videos (VOY), TNG-Sounds
        46 => 'series:1', 48 => 'series:5', 23 => 'series:1', 50 => 'series:3',
        // Intern
        39 => 'overview:imprint',
    ],

    // Kurz-URLs aus der alten .htaccess => Ziel ("rubric:<rubriken.id>" bzw. "ressort:<bereiche.id>" wie oben
    // oder eine der Zielangaben oben)
    'path_redirects' => [
        '/quoten.php' => 'rubric:46', '/quoten.stvc' => 'rubric:46',
        '/enterprise/quoten.php' => 'rubric:48', '/enterprise/quoten.stvc' => 'rubric:48',
        '/promos.php' => 'rubric:23', '/promos.stvc' => 'rubric:23',
        '/tng' => 'ressort:8',
    ],

    // Fruehere Ordner der Episodenguides (alte .htaccess-Regeln und Links in Altinhalten, gleiche episodennummer):
    // serien.id (alt) => Ordner, in denen episode_<episodennummer>.php|stvc lag.
    'episode_aliases' => [
        1 => ['episoden', 'previews'],
        2 => ['classic/episoden'],
        3 => ['tng/episoden'],
        5 => ['enterprise/episoden', 'enterprise'],
    ],

    // Basisordner, gegen die relative Links in Altinhalten aufgeloest werden (in dieser Reihenfolge). Die News
    // wurden im alten "newssystem" geschrieben (newsanzeigen.php?id=..., ../episoden/...).
    'relative_link_bases' => ['/', '/newssystem/'],

    // Hosts, deren Links als interne Altlinks gelten
    'legacy_hosts' => ['voyager-center.de', 'www.voyager-center.de', 'voyagercenter.de', 'www.voyagercenter.de', 'stvc.de', 'www.stvc.de'],
];
