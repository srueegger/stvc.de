<?php

return [
    // Passwort der Demo-Teammitglieder (nur lokal, siehe DemoSeeder).
    'demo_password' => env('DEMO_PASSWORD', 'password'),

    'legacy' => [
        // Absoluter Pfad zum entpackten Alt-Webroot (homedir/public_html), fuer den Import (stvc:import).
        'public_html' => env('STVC_LEGACY_PUBLIC_HTML'),

        // Pfad der git-ignorierten JSON-Datei {"Alt-Nickname": "Nickname im neuen System"} fuer
        // LegacyNickname::resolve(); leer = keine Zuordnung. Gelesen und geprueft wird sie erst im Import.
        'nickname_aliases' => env('STVC_NICKNAME_ALIASES'),
    ],

    // Name und Claim der oeffentlichen Seite (Titel, Kopf, Fuss, Meta-Beschreibung der Startseite).
    'site' => [
        'name' => 'STVC',
        'long_name' => 'Star Trek Voyager Center',
        'tagline' => 'Ein ehrenamtliches Fanprojekt seit 2000.',
        'description' => 'Das Star Trek Voyager Center: News, Rezensionen, Episodenguides und Hintergründe zu allen Star-Trek-Serien – ein ehrenamtliches Fanprojekt seit 2000.',
    ],

    // Adresse der archivierten Alt-Seite (Community-Kasten der Startseite); leer = kein Link.
    'legacy_site_url' => env('STVC_LEGACY_SITE_URL'),

    'redirects' => [
        // Treffer gespeicherter Weiterleitungen zaehlen (hits, last_hit_at).
        'count_hits' => true,
        // Alt-Ordner (erstes Pfadsegment, klein) => neue Uebersicht fuer unbekannte Altpfade
        // ohne gespeicherten Elternpfad (302). Nur diese Ordner und Pfade mit Altendung
        // (RedirectResolver::LEGACY_EXTENSIONS) gelten als Altpfade; alles uebrige liefert 404.
        // Liste: Wurzelordner der alten Webroot und Rewrite-Praefixe ihrer .htaccess, dazu
        // Serienordner aelterer Fassungen (tng, ds9, classic, newssystem).
        'legacy_folders' => [
            // Serien und Episodenfuehrer
            'voyager' => '/serien',
            'enterprise' => '/serien',
            'tng' => '/serien',
            'ds9' => '/serien',
            'classic' => '/serien',
            'serienguide' => '/serien',
            'episoden' => '/serien',
            'previews' => '/serien',
            // Magazin
            'artikel' => '/magazin',
            'newssystem' => '/magazin',
            'aktuell' => '/magazin',
            'news' => '/magazin/news',
            // Archiv
            'dossiers' => '/archiv',
            'technikcenter' => '/archiv',
            // Community-Bereiche (Chat, Bruecke, Banner, Blogs, Padds): vorerst Startseite, bis
            // Phase 2 sie ersetzt bzw. 1d sie auf die archivierte Alt-Seite leitet. Alte Profile
            // (RedirectResolver::legacyProfile) und alles unter /community/forum/ (LegacyForumUrl,
            // Rest auf /forum) leitet der RedirectResolver vorher selbst weiter.
            'community' => '/',
            'blogs' => '/',
            'chat_insider' => '/',
            'fremdeingriffe' => '/',
            'diesunddas' => '/',
            // Ohne Gegenstueck auf der neuen Seite: Startseite
            'downloads' => '/',
            'media' => '/',
            'flashdateien' => '/',
            'intern' => '/',
            'redaktionssystem' => '/',
            'rubrikstrukturen' => '/',
            'serverfehler' => '/',
            'cgi-bin' => '/',
            'css' => '/',
            'javascripts' => '/',
            'stylesheets' => '/',
            'voyagercenter.de' => '/',
        ],
    ],

    'community' => [
        // Einladung der Altmitglieder (stvc:invite-legacy-members): echter Versand nur mit true.
        // Gesperrt, bis die Community freigegeben ist; der Test-Versand (--test) braucht ihn nicht.
        'invitations_enabled' => env('STVC_INVITATIONS_ENABLED', false),

        // Unternavigation des Community-Bereichs (x-layouts.community). "auth" => true: nur fuer
        // Angemeldete; "{profile}" wird zur Profil-Adresse des Angemeldeten; "route" statt "url"
        // nennt eine benannte Route (die Config wird vor den Routen geladen). "moderation" => true:
        // nur fuer Mitglieder, die mindestens ein Forum moderieren, mit der Zahl offener Meldungen
        // (je Anfrage gelesen, nie gecacht). "subscriptions" => true: fuer bestaetigte Mitglieder die
        // Zahl abonnierter Themen mit ungelesenen Beitraegen (ebenso je Anfrage, eine Abfrage).
        // Die Nachrichten kommen mit 2d als weiterer Eintrag hinzu.
        'nav' => [
            ['label' => 'Forum', 'route' => 'forum.index', 'auth' => false, 'subscriptions' => true],
            ['label' => 'Mitglieder', 'url' => '/mitglieder', 'auth' => false],
            ['label' => 'Mein Profil', 'url' => '{profile}', 'auth' => true],
            ['label' => 'Konto', 'route' => 'account.show', 'auth' => true],
            ['label' => 'Moderation', 'route' => 'forum.moderation.reports', 'auth' => true, 'moderation' => true],
        ],
    ],

    // Maximalwerte der Bewertungsskalen je Rezensionstyp.
    'review_scales' => [
        'film' => 5,
        'game' => 4,
    ],

    // Eintraege pro Seite.
    'per_page' => [
        'magazine' => 24,
        'author' => 20,
        'archive' => 50,
        'gallery' => 48,
    ],

    'cache' => [
        // Lebensdauer der Seiten-Fragmente (App\Support\SiteCache) in Sekunden. Aenderungen an
        // Inhalten wirken sofort (Inhaltsversion); die TTL begrenzt nur zeitgesteuerte Faelle.
        'ttl' => (int) env('STVC_CACHE_TTL', 600),
    ],

    'forum' => [
        // Eintraege pro Seite (Pagination mit ?page=).
        'posts_per_page' => 20,
        'threads_per_page' => 30,
        'search_per_page' => 20,
    ],

    'search' => [
        // Treffer je Gruppe (Episoden, Artikel, Charaktere, Archiv).
        'per_type' => 10,
        // Kuerzere Suchbegriffe liefern keine Treffer.
        'min_length' => 2,
    ],
];
