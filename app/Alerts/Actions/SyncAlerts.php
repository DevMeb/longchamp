<?php

namespace App\Alerts\Actions;

use App\Alerts\Models\Alert;
use App\Models\User;

/**
 * Met à jour les alertes d'une personne pour une famille de sujets : crée celles qui manquent (jamais deux
 * fois la même clé), et marque comme lues celles dont la cause a disparu (loyer payé, caution réglée…).
 */
class SyncAlerts
{
    /**
     * @param  string  $famille  préfixe des types concernés, ex. « hotel. »
     * @param  array<string, array{type: string, titre: string, detail: string, lien: string, action: string}>  $actuelles  clé → alerte
     * @return int Nombre d'alertes créées
     */
    public function handle(User $user, string $famille, array $actuelles): int
    {
        $creees = 0;
        foreach ($actuelles as $cle => $alerte) {
            ['type' => $type] = $alerte;
            unset($alerte['type']);
            $ligne = Alert::firstOrCreate(
                ['notifiable_type' => $user->getMorphClass(), 'notifiable_id' => $user->id, 'key' => $cle],
                ['type' => $type, 'data' => $alerte],
            );
            if ($ligne->wasRecentlyCreated) {
                $creees++;
            } elseif ($ligne->data != $alerte) {
                // Montant changé (paiement partiel) : le texte suit, sans redevenir « Nouveau »
                $ligne->update(['data' => $alerte]);
            }
        }

        // Clé libérée : si la cause revient (paiement annulé, nouvelle sortie), une nouvelle alerte se crée
        $finies = fn () => Alert::for($user)->where('type', 'like', $famille.'%')->whereNotNull('key')->whereNotIn('key', array_map(strval(...), array_keys($actuelles)));
        $finies()->unread()->update(['read_at' => now()]);
        $finies()->update(['key' => null]);
        // Elles nomment un locataire et sa dette : pas gardées plus de 6 mois une fois finies
        Alert::for($user)->whereNull('key')->where('read_at', '<', now()->subMonths(6))->delete();

        return $creees;
    }
}
