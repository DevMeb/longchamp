<?php

namespace App\Monitoring\Actions;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Prévient Mehdi par e-mail d'un problème technique (jamais le patron). Aucune donnée de l'hôtel dans le
 * message : le détail est dans les journaux. Une même panne n'envoie qu'un e-mail par heure.
 */
class ReportFailure
{
    /** @return bool L'e-mail est-il parti ? */
    public function handle(string $quoi): bool
    {
        $adresse = config('site.alertes_techniques');
        $cle = 'panne.'.hash('xxh128', $quoi);
        if (blank($adresse) || $this->alreadySent($cle)) {
            return false;
        }

        try {
            // Envoi direct, sans la file : elle est peut-être elle-même en panne
            Mail::raw(
                "Problème sur Le Longchamp : {$quoi}\n\n"
                .'Date : '.now(config('site.timezone'))->format('d/m/Y H:i')."\n"
                ."Détail : docker logs --tail 100 lgc_scheduler (ou lgc_queue), ou Dozzle.\n",
                fn ($message) => $message->to($adresse)->subject("[Le Longchamp] {$quoi}"),
            );

            return true;
        } catch (Throwable $erreur) {
            report($erreur);
            // Pas parti : la prochaine panne doit réessayer
            rescue(fn () => Cache::store('file')->forget($cle), report: false);

            return false;
        }
    }

    /** Cache en fichiers : celui de la base serait en panne avec elle. Dans le doute, l'e-mail part. */
    private function alreadySent(string $cle): bool
    {
        return (bool) rescue(fn (): bool => ! Cache::store('file')->add($cle, true, now()->addHour()), false, report: false);
    }
}
