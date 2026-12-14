<?php

use App\Http\Middleware\AwardDailyVisit;
use App\Http\Middleware\TouchLastSeen;
use App\Routing\RedirectResolver;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\MalformedUrlException;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\AuthenticateSession;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Oeffentliches Frontend: Gaeste zur Mitglieder-Anmeldung, Angemeldete von Gastseiten zur Startseite.
        // Das Filament-Panel leitet mit eigener Middleware weiter auf /admin/login.
        $middleware->redirectGuestsTo('/anmelden');
        $middleware->redirectUsersTo('/');

        // Alle Mitgliederseiten: angemeldet und E-Mail-Adresse bestaetigt.
        $middleware->group('member', ['auth', 'verified']);

        // Neues Passwort (Zuruecksetzen, Zurueckholen) meldet alle anderen Sessions ab.
        $middleware->appendToGroup('web', AuthenticateSession::class);

        // Zuletzt gesehen: hoechstens alle 5 Minuten, ohne Model-Events und ohne Seiten-Cache.
        $middleware->appendToGroup('web', TouchLastSeen::class);

        // Taeglicher Besuch: 5 Punkte fuer die erste Seite des Tages (bestaetigte Mitglieder).
        $middleware->appendToGroup('web', AwardDailyVisit::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Alte Adressen vor dem 404 auf Weiterleitungen pruefen (null = normales 404).
        // Auch Latin-1-kodierte Altlinks (%FC), die ValidatePathEncoding mit 400 abweist.
        $exceptions->render(fn (NotFoundHttpException $e, Request $request) => app(RedirectResolver::class)->respond($request));
        $exceptions->render(fn (MalformedUrlException $e, Request $request) => app(RedirectResolver::class)->respond($request));
    })->create();
