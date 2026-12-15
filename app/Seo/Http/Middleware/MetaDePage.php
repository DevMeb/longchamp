<?php

namespace App\Seo\Http\Middleware;

use App\Seo\DonneesStructurees;
use App\Seo\Pages;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/** Partage les meta de la page au Blade (rendu serveur) et à Vue (prop `meta`), depuis Pages::META. */
class MetaDePage
{
    public function handle(Request $request, Closure $next): Response
    {
        self::partager(Pages::meta($request), DonneesStructurees::pour($request->route()?->getName()));

        return $next($request);
    }

    /**
     * Aussi appelé par le gestionnaire d'exceptions : une page d'erreur ne garde pas les meta de la page demandée.
     *
     * @param  array{title: string, description: string, url: string}  $meta
     * @param  array<string, mixed>|null  $jsonLd
     */
    public static function partager(array $meta, ?array $jsonLd = null): void
    {
        View::share(['meta' => $meta, 'jsonLd' => $jsonLd ? DonneesStructurees::encoder($jsonLd) : null]);
        Inertia::share('meta', $meta);
    }
}
