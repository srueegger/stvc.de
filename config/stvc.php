<?php

return [
    // Passwort der Demo-Teammitglieder (nur lokal, siehe DemoSeeder).
    'demo_password' => env('DEMO_PASSWORD', 'password'),

    'legacy' => [
        // Absoluter Pfad zum entpackten Alt-Webroot (homedir/public_html), fuer den Import (stvc:import).
        'public_html' => env('STVC_LEGACY_PUBLIC_HTML'),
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
        // Alt-Ordner (erstes Pfadsegment) => neue Uebersicht fuer unbekannte Altpfade (Werte ab Task 3).
        'legacy_folders' => [],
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

    'search' => [
        // Treffer je Gruppe (Episoden, Artikel, Charaktere, Archiv).
        'per_type' => 10,
        // Kuerzere Suchbegriffe liefern keine Treffer.
        'min_length' => 2,
    ],
];
