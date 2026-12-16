<?php

namespace App\Hotel\Actions;

use App\Alerts\Actions\SyncAlerts;
use App\Hotel\Enums\StayStatus;
use App\Hotel\Models\Invoice;
use App\Hotel\Models\Stay;
use App\Hotel\Services\FrenchDates;
use App\Hotel\Services\HotelCalendar;
use App\Hotel\Services\Standing;
use App\Hotel\Services\TenantDirectory;
use App\Models\User;
use App\Money\Money;

/**
 * Alertes de l'hôtel, pour chaque compte qui y a accès : loyers pas payés, CAF, départs, cautions à régler.
 * Lancé chaque nuit et à l'ouverture de l'accueil ou des alertes : un loyer encaissé éteint son alerte aussitôt.
 */
class GenerateAlerts
{
    public function __construct(
        private readonly TenantDirectory $tenants,
        private readonly SyncAlerts $syncAlerts,
    ) {}

    /** @return int Nombre d'alertes créées */
    public function handle(): int
    {
        $alertes = $this->current();
        $creees = 0;
        foreach (User::all()->filter(fn (User $user): bool => $user->can('hotel.acceder')) as $user) {
            $creees += $this->syncAlerts->handle($user, 'hotel.', $alertes);
        }

        return $creees;
    }

    /** @return array<string, array{type: string, titre: string, detail: string, lien: string, action: string}> */
    private function current(): array
    {
        $alertes = [];
        foreach ($this->tenants->present() as $stay) {
            $alertes += $this->money($stay) + $this->departure($stay);
        }

        $aRegler = Stay::where('status', StayStatus::Ended)->whereHas('deposit', fn ($caution) => $caution->whereNull('settlement'))->with('person', 'deposit')->get();
        foreach ($aRegler as $stay) {
            $alertes["caution:{$stay->id}"] = [
                'type' => 'hotel.caution',
                'titre' => "Caution de {$stay->person->shortName()} à régler",
                'detail' => Money::format((int) $stay->deposit?->amount_cents).' · parti le '.($stay->end_date === null ? '' : FrenchDates::full($stay->end_date)),
                'lien' => "/hotel/locataires/{$stay->id}",
                'action' => 'Voir la fiche',
            ];
        }

        foreach ($this->tenants->gone()->filter(fn (Stay $stay): bool => $stay->undecidedCredit() > 0) as $stay) {
            $alertes["rendre:{$stay->id}"] = [
                'type' => 'hotel.argent_a_rendre',
                'titre' => "Argent à rendre à {$stay->person->shortName()}",
                'detail' => Money::format($stay->undecidedCredit()).' payés en trop · parti le '.($stay->end_date === null ? '' : FrenchDates::full($stay->end_date)),
                'lien' => "/hotel/locataires/{$stay->id}",
                'action' => 'Voir la fiche',
            ];
        }

        return $alertes;
    }

    /** @return array<string, array{type: string, titre: string, detail: string, lien: string, action: string}> */
    private function money(Stay $stay): array
    {
        $alertes = [];
        $nom = $stay->person->shortName();
        $chambre = $stay->currentOccupation?->room->number;
        $etat = Standing::of($stay);

        // Ce que la CAF aurait dû verser : le locataire n'y est pour rien. Compté par séjour, car sa part d'un mois
        // a pu payer la facture du mois d'avant (l'argent va toujours sur la plus ancienne).
        $manqueCaf = 0;
        foreach (Standing::cafOverdue($stay) as $invoice) {
            $manqueCaf += (int) $stay->usualCafAmount();
            $alertes["caf:{$invoice->id}"] = [
                'type' => 'hotel.caf_en_retard',
                'titre' => 'La CAF n’a pas versé',
                'detail' => "APL de {$nom} pour ".$invoice->period_start->locale('fr')->isoFormat('MMMM').' : toujours rien le '.FrenchDates::day(Standing::cafLimit($invoice)),
                'lien' => "/hotel/locataires/{$stay->id}",
                'action' => 'Voir la fiche',
            ];
        }

        foreach ($stay->invoices->filter(fn (Invoice $invoice): bool => $invoice->isLate(HotelCalendar::today())) as $invoice) {
            $du = $invoice->remaining() - $etat->expectedFor($invoice);
            $partCaf = min($du, $manqueCaf);
            $manqueCaf -= $partCaf;
            $du -= $partCaf;
            if ($du > 0) {
                $alertes["loyer:{$invoice->id}"] = [
                    'type' => 'hotel.loyer_en_retard',
                    'titre' => "{$nom} n’a pas payé",
                    'detail' => Money::format($du)." pour la chambre {$chambre}, à payer le ".FrenchDates::day($invoice->due_date),
                    'lien' => "/hotel/encaisser?locataire={$stay->id}",
                    'action' => 'Encaisser',
                ];
            }
        }

        return $alertes;
    }

    /** @return array<string, array{type: string, titre: string, detail: string, lien: string, action: string}> */
    private function departure(Stay $stay): array
    {
        $depart = $stay->planned_end_date;
        $today = HotelCalendar::today();
        if ($depart === null || $depart->gt($today->addDay())) {
            return [];
        }

        return ["depart:{$stay->id}:{$depart->toDateString()}" => [
            'type' => 'hotel.depart_prevu',
            'titre' => "Départ de {$stay->person->shortName()} le ".FrenchDates::day($depart),
            'detail' => "Chambre {$stay->currentOccupation?->room->number}. Elle se libère quand vous faites la sortie.",
            'lien' => "/hotel/locataires/{$stay->id}/sortir",
            'action' => 'Faire sortir',
        ]];
    }
}
