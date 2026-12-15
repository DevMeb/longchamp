<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Seo\Http\Middleware\MetaDePage;
use App\Seo\Pages;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withCommands([
        __DIR__.'/../app/Legal/Console',
    ])
    ->withMiddleware(function (Middleware $middleware): void {
        // L'app n'est joignable que via le reverse proxy nginx du réseau Docker : on lui fait confiance.
        // X-Forwarded-Host n'est pas pris en compte : le nom de domaine vient de APP_URL / du proxy, pas d'un en-tête client.
        $middleware->trustProxies(at: '*', headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO | Request::HEADER_X_FORWARDED_PORT);

        $middleware->web(append: [
            MetaDePage::class,
            HandleInertiaRequests::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->respond(function (Response $response, Throwable $exception, Request $request) {
            if ($request->expectsJson()) {
                return $response;
            }

            $status = $response->getStatusCode();

            // Formulaire envoyé après expiration de la session, ou trop d'envois : retour sur la
            // page avec un message en français plutôt que la page d'erreur anglaise de Laravel.
            if ($status === 419) {
                return back()->with('error', 'La page a expiré. Merci de renvoyer votre message.');
            }

            if ($status === 429) {
                return back()->with('error', 'Trop d\'envois en peu de temps. Réessayez dans une minute.');
            }

            // Page d'erreur : meta du site, pas celles de la page demandée
            if ($status === 404 || ($status >= 500 && ! config('app.debug'))) {
                MetaDePage::partager(Pages::parDefaut($request));
            }

            if ($status === 404) {
                return Inertia::render('Errors/NotFound')->toResponse($request)->setStatusCode(404);
            }

            if ($status >= 500 && ! config('app.debug')) {
                return Inertia::render('Errors/ServerError')->toResponse($request)->setStatusCode($status);
            }

            return $response;
        });
    })->create();
