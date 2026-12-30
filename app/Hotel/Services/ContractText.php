<?php

namespace App\Hotel\Services;

use App\Hotel\Models\Stay;
use App\Money\Money;
use App\Settings\Models\Establishment;

/**
 * Texte du contrat et du règlement intérieur : le même à l'écran, sur le PDF et sur l'affiche. Le changer = changer
 * aussi config/contrat.php (version, et valide). Projet du 19/12/2026, un mois renouvelable (décision du 30/12/2026).
 */
class ContractText
{
    public static function isValidated(): bool
    {
        return (bool) config('contrat.valide');
    }

    /**
     * $withInspection : un état des lieux est joint (toujours pour un nouvel arrivant).
     *
     * @return list<array{titre: string, textes: list<string>}>
     */
    public function articles(Stay $stay, bool $withInspection): array
    {
        $hotel = Establishment::current();
        $room = $stay->currentOccupation?->room;
        $loyer = $stay->rentOn(HotelCalendar::today()) ?? $stay->rents->first();
        $personnes = $loyer->occupants ?? 1;
        $debut = $stay->start_date->locale('fr')->isoFormat('Do MMMM YYYY');
        $caution = (int) $stay->deposit?->amount_cents;

        return [
            ['titre' => 'Les parties', 'textes' => [
                "Entre {$hotel->legal_name}, {$hotel->address}, {$hotel->registration()}, « l’hôtel », et {$stay->person->fullName()}, « le locataire ».",
            ]],
            ['titre' => 'La chambre', 'textes' => [
                "L’hôtel loue au locataire la chambre {$room?->number}, {$room?->zone->name}, meublée, pour {$personnes} ".($personnes > 1 ? 'personnes' : 'personne').'. '.$room?->equipment().'.',
            ]],
            ['titre' => 'Durée', 'textes' => [
                $stay->isResumed()
                    ? "Le locataire occupe la chambre depuis le {$debut}. La location est d’un mois renouvelable."
                    : "La location commence le {$debut}, pour un mois.",
                'Elle se renouvelle ensuite de mois en mois, aux mêmes conditions.',
            ]],
            ['titre' => 'Loyer', 'textes' => [
                'Le loyer est de '.Money::format((int) $loyer?->amount_cents)." par mois. Il se paie d’avance, le {$stay->billing_day} de chaque mois, en espèces contre reçu ou par virement.",
                'Si la CAF verse une aide directement à l’hôtel, elle est déduite et le locataire paie le reste.',
            ]],
            ['titre' => 'Dépôt de garantie (caution)', 'textes' => [
                $caution > 0
                    ? 'Le locataire a versé '.Money::format($caution).' en espèces. Cette somme est rendue après son départ, moins les loyers encore dus et le coût des dégradations, justificatifs à l’appui.'
                    : 'Aucun dépôt de garantie n’a été versé.',
            ]],
            ['titre' => 'État des lieux, clés et badges', 'textes' => [
                $withInspection
                    ? 'L’état des lieux d’entrée est fait dans la chambre, en présence du locataire et de l’hôtel. Il est joint à ce contrat. Un autre est fait au départ, et les deux sont comparés.'
                    : 'Un état des lieux peut être fait à tout moment, en présence du locataire et de l’hôtel, et signé à part. Un autre est fait au départ.',
                'Une clé ou un badge perdu est facturé à son prix de remplacement.',
            ]],
            ['titre' => 'Entretien et dégradations', 'textes' => [
                'Le locataire garde sa chambre propre et la rend propre. Il signale vite toute panne ou fuite.',
                'Les dégradations causées par le locataire ou ses visiteurs lui sont facturées au coût réel, justificatif à l’appui. L’usure normale n’est pas facturée.',
            ]],
            ['titre' => 'Départ', 'textes' => [
                'Le locataire peut partir à tout moment, en prévenant l’hôtel par écrit un mois à l’avance.',
                'L’hôtel peut mettre fin au contrat dans les cas et les délais prévus par la loi.',
            ]],
            ['titre' => 'Règlement intérieur', 'textes' => [
                'Le règlement intérieur est joint à ce contrat. Le locataire l’a lu et s’engage à le respecter.',
            ]],
        ];
    }

    /** @return list<array{titre: string, regles: list<string>}> */
    public function rules(): array
    {
        return [
            ['titre' => 'Propreté', 'regles' => [
                'Chacun garde sa chambre propre. Un balai et une pelle sont à chaque étage : remettez-les à leur place après usage.',
                'Laissez la cuisine, la douche et les WC partagés propres après chaque passage.',
                'Les poubelles se descendent dans un sac fermé. Rien ne reste dans les couloirs.',
            ]],
            ['titre' => 'Calme et respect', 'regles' => [
                'Pas de bruit qui gêne les voisins, surtout entre 22 h et 7 h.',
                'Violences, menaces et insultes sont interdites.',
                'Vous pouvez recevoir des visiteurs : vous êtes responsable d’eux. Personne d’autre que les occupants prévus au contrat ne s’installe dans la chambre.',
                'Les animaux familiers sont acceptés s’ils ne font ni dégâts ni gêne.',
            ]],
            ['titre' => 'Sécurité', 'regles' => [
                'Il est interdit de fumer dans les parties communes.',
                'Pas de réchaud à gaz, de bougie ni de chauffage d’appoint dans les chambres.',
                'Ne bloquez jamais les couloirs, les sorties ni les détecteurs de fumée.',
            ]],
            ['titre' => 'Chambre', 'regles' => [
                'Pas de travaux, de trou ni de changement de serrure sans l’accord écrit de l’hôtel.',
                'Les meubles de l’hôtel restent dans la chambre.',
                'Signalez tout de suite une panne, une fuite, une clé ou un badge perdu. Une clé ou un badge perdu est facturé à son prix de remplacement.',
                'L’hôtel entre dans la chambre avec votre accord, sauf urgence (fuite, incendie).',
            ]],
            ['titre' => 'Dégradations', 'regles' => [
                'Ce qui est cassé ou abîmé par vous ou vos visiteurs vous est facturé au coût réel. Il n’y a pas d’amende.',
            ]],
        ];
    }
}
