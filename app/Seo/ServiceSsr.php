<?php

namespace App\Seo;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Vite;
use Inertia\Inertia;
use Inertia\Ssr\SsrErrorType;
use Inertia\Ssr\SsrRenderFailed;

/**
 * Appels au service de rendu serveur (SSR, container Node `ssr`).
 *
 * Si le service ne répond pas, la page part sans HTML pré-rendu et le navigateur la construit :
 * le site reste en ligne. Mais un container arrêté coûte ~4 s par page (la résolution DNS de
 * Docker échoue lentement, sans que libcurl puisse l'interrompre). Après un échec de connexion,
 * le SSR est donc suspendu PAUSE secondes : une seule page lente au lieu de toutes.
 *
 * Application sans pages à référencer : scripts/retirer-ssr.sh retire tout le SSR.
 */
final class ServiceSsr
{
    public const string CLE_PAUSE = 'ssr-injoignable';

    public const int PAUSE = 30;

    public static function configurer(): void
    {
        Inertia::configureSsrRequestUsing(fn (PendingRequest $requete) => $requete->connectTimeout(1)->timeout(3));

        // Pages réservées aux connectés : rien à référencer, rendu par le navigateur seul
        Inertia::withoutSsr(['admin', 'admin/*', 'login']);

        // Remplace la lecture de inertia.ssr.enabled par Inertia : la reprendre ici. Pas de SSR
        // non plus avec `npm run dev` (Vite en mode hot : aucun plugin ne sert le rendu). Le cache
        // est en base : s'il est injoignable, on tente le SSR plutôt que d'échouer ici.
        Inertia::disableSsr(fn () => ! config('inertia.ssr.enabled')
            || Vite::isRunningHot()
            || rescue(fn () => Cache::has(self::CLE_PAUSE), false, report: false));

        Event::listen(SsrRenderFailed::class, function (SsrRenderFailed $echec) {
            if ($echec->type === SsrErrorType::Connection) {
                rescue(fn () => Cache::put(self::CLE_PAUSE, true, self::PAUSE), report: false);
            }
            Log::warning('Rendu SSR impossible, page envoyée sans pré-rendu', [
                'type' => $echec->type->value,
                'page' => $echec->component(),
                'erreur' => $echec->error,
            ]);
        });
    }
}
