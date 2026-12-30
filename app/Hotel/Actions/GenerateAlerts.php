<?php

namespace App\Hotel\Actions;

use App\Alerts\Actions\SyncAlerts;
use App\Hotel\Enums\PayerKind;
use App\Hotel\Enums\StayStatus;
use App\Hotel\Models\Invoice;
use App\Hotel\Models\Payment;
use App\Hotel\Models\Stay;
use App\Hotel\Services\ContractDirectory;
use App\Hotel\Services\FrenchDates;
use App\Hotel\Services\HotelCalendar;
use App\Hotel\Services\InspectionDirectory;
use App\Hotel\Services\ReservationDirectory;
use App\Hotel\Services\Standing;
use App\Hotel\Services\TenantDirectory;
use App\Models\User;
use App\Money\Money;

/**
 * Alertes de l'hôtel, pour chaque compte qui y a accès : loyers pas payés, CAF, états des lieux, arrivées, départs, cautions à régler.
 * Lancé chaque nuit et à l'ouverture de l'accueil ou des alertes : un loyer encaissé éteint son alerte aussitôt.
 */
class GenerateAlerts
{
    public function __construct(
        private readonly TenantDirectory $tenants,
        private readonly InspectionDirectory $inspections,
        private readonly ReservationDirectory $reservations,
        private readonly ContractDirectory $contracts,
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
            $alertes += $this->money($stay) + $this->departure($stay) + $this->inspection($stay) + $this->contract($stay) + $this->exits($stay);
        }

        foreach ($this->reservations->upcoming()->filter(fn (Stay $stay): bool => $stay->start_date->lte(HotelCalendar::today())) as $stay) {
            $aujourdhui = $stay->start_date->equalTo(HotelCalendar::today());
            $alertes["arrivee:{$stay->id}:{$stay->start_date->toDateString()}".($aujourdhui ? '' : ':passee')] = [
                'type' => 'hotel.arrivee',
                'titre' => $aujourdhui ? "{$stay->person->shortName()} arrive aujourd’hui" : "{$stay->person->shortName()} devait arriver le ".FrenchDates::day($stay->start_date),
                'detail' => "Chambre {$stay->currentOccupation?->room->number}, réservée.".($aujourdhui ? '' : ' Faites entrer, ou annulez la réservation.'),
                'lien' => "/hotel/locataires/{$stay->id}",
                'action' => 'Voir la réservation',
            ];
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

        foreach ($this->tenants->gone() as $stay) {
            // Versement encore attendu après le départ
            $alertes += $this->caf($stay) + $this->exits($stay);
            $aRendre = $stay->undecidedCredit();
            if ($aRendre > 0) {
                $deLaCaf = $stay->payments->contains(fn (Payment $payment): bool => $payment->undecided() > 0 && $payment->payer_kind === PayerKind::Caf);
                $cautionUtilisee = $deLaCaf && $stay->payments->contains(fn (Payment $payment): bool => $payment->cancelled_at === null && $payment->payer_kind === PayerKind::Deposit);
                $alertes["rendre:{$stay->id}"] = [
                    'type' => 'hotel.argent_a_rendre',
                    'titre' => $deLaCaf ? "Argent en trop : {$stay->person->shortName()}" : "Argent à rendre à {$stay->person->shortName()}",
                    'detail' => Money::format($aRendre).match (true) {
                        $cautionUtilisee => ' · la CAF a payé, mais sa caution avait servi à sa place : à lui rendre',
                        $deLaCaf => ' · versés par la CAF : à vérifier avant de rendre',
                        default => ' payés en trop',
                    }.($stay->end_date === null ? '' : ' · parti le '.FrenchDates::full($stay->end_date)),
                    'lien' => "/hotel/locataires/{$stay->id}",
                    'action' => 'Voir la fiche',
                ];
            }
        }

        return $alertes;
    }

    /** @return array<string, array{type: string, titre: string, detail: string, lien: string, action: string}> */
    private function money(Stay $stay): array
    {
        $alertes = $this->caf($stay);
        $etat = Standing::of($stay);

        foreach ($stay->invoices->filter(fn (Invoice $invoice): bool => $invoice->isLate(HotelCalendar::today())) as $invoice) {
            $du = $etat->tenantPartOf($invoice);
            if ($du > 0) {
                $alertes["loyer:{$invoice->id}"] = [
                    'type' => 'hotel.loyer_en_retard',
                    'titre' => "{$stay->person->shortName()} n’a pas payé",
                    'detail' => Money::format($du)." pour la chambre {$stay->currentOccupation?->room->number}, à payer le ".FrenchDates::day($invoice->due_date),
                    'lien' => "/hotel/encaisser?locataire={$stay->id}",
                    'action' => 'Encaisser',
                ];
            }
        }

        return $alertes;
    }

    /** @return array<string, array{type: string, titre: string, detail: string, lien: string, action: string}> */
    private function caf(Stay $stay): array
    {
        $alertes = [];
        foreach (Standing::of($stay)->cafLateMonths as ['invoice' => $invoice, 'limit' => $limite]) {
            $alertes["caf:{$invoice->id}"] = [
                'type' => 'hotel.caf_en_retard',
                'titre' => 'La CAF n’a pas versé',
                'detail' => "APL de {$stay->person->shortName()} pour ".$invoice->period_start->locale('fr')->isoFormat('MMMM').' : toujours rien le '.FrenchDates::day($limite),
                'lien' => "/hotel/locataires/{$stay->id}",
                'action' => 'Voir la fiche',
            ];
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

    /** @return array<string, array{type: string, titre: string, detail: string, lien: string, action: string}> */
    private function exits(Stay $stay): array
    {
        $alertes = [];
        foreach ($this->inspections->exitsToDo($stay) as ['occupation' => $occupation, 'papier' => $papier]) {
            $alertes["etat_lieux_sortie:{$occupation->id}"] = [
                'type' => 'hotel.etat_des_lieux',
                'titre' => "État des lieux de sortie à finir : {$stay->person->shortName()}",
                'detail' => "Chambre {$occupation->room->number}.".($papier ? ' Le papier signé est à prendre en photo.' : ' À faire avant de la relouer.'),
                'lien' => "/hotel/locataires/{$stay->id}",
                'action' => 'Voir la fiche',
            ];
        }

        return $alertes;
    }

    /**
     * Nouvel arrivant dont le contrat n'est pas signé, une fois l'état des lieux commencé ou fait ; ou papier à
     * photographier. Rien pour les locataires déjà là : le patron les fait signer quand il veut.
     *
     * @return array<string, array{type: string, titre: string, detail: string, lien: string, action: string}>
     */
    private function contract(Stay $stay): array
    {
        $papier = $stay->contracts()->valid()->whereNull('completed_at')->exists();
        if (! $papier && ($stay->isResumed() || ! $this->contracts->toSign($stay) || $this->contracts->inspection($stay)?->isClosed() !== true)) {
            return [];
        }

        return ["contrat:{$stay->id}" => [
            'type' => 'hotel.contrat',
            'titre' => "Contrat à signer : {$stay->person->shortName()}",
            'detail' => "Chambre {$stay->currentOccupation?->room->number}.".($papier ? ' Le papier signé est à prendre en photo.' : ''),
            'lien' => "/hotel/locataires/{$stay->id}/contrat",
            'action' => 'Voir le contrat',
        ]];
    }

    /** @return array<string, array{type: string, titre: string, detail: string, lien: string, action: string}> */
    private function inspection(Stay $stay): array
    {
        $etat = $this->inspections->forStay($stay);
        if (! $etat['rappeler']) {
            return [];
        }

        return ["etat_lieux:{$stay->currentOccupation?->id}" => [
            'type' => 'hotel.etat_des_lieux',
            'titre' => "État des lieux à faire : {$stay->person->shortName()}",
            'detail' => "Chambre {$stay->currentOccupation?->room->number}.".($etat['etape'] === 'papier' ? ' Le papier signé est à prendre en photo.' : ''),
            'lien' => "/hotel/locataires/{$stay->id}",
            'action' => 'Voir la fiche',
        ]];
    }
}
