<?php

return [
    // Passwort der Demo-Teammitglieder (nur lokal, siehe DemoSeeder).
    'demo_password' => env('DEMO_PASSWORD', 'password'),

    'legacy' => [
        // Absoluter Pfad zum entpackten Alt-Webroot (homedir/public_html), fuer den Import (stvc:import).
        'public_html' => env('STVC_LEGACY_PUBLIC_HTML'),
    ],
];
