<?php

use App\Routing\RedirectResolver;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\MalformedUrlException;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        //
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
