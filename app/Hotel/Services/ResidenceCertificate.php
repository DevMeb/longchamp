<?php

namespace App\Hotel\Services;

use App\Hotel\Enums\InvoiceKind;
use App\Hotel\Enums\StayStatus;
use App\Hotel\HotelRuleException;
use App\Hotel\Models\Invoice;
use App\Hotel\Models\Stay;
use App\Money\Money;
use Carbon\CarbonImmutable;

/**
 * Ce qu'écrit une attestation de résidence, le jour où elle est faite : le même texte à l'écran et sur le PDF.
 * Séjour d'un mois renouvelable (décision du 30/12/2026), aux dates de la période de facturation en cours.
 */
class ResidenceCertificate
{
    /** @return array{locataire: string, chambre: string, arrivee: string, sejour: string, loyer: string} */
    public function content(Stay $stay): array
    {
        $today = HotelCalendar::today();
        if ($stay->status !== StayStatus::Active || $stay->billing_day === null) {
            throw new HotelRuleException('Une attestation se fait seulement pour un locataire présent.');
        }
        if ($stay->start_date->gt($today)) {
            throw new HotelRuleException('Il n’est pas encore arrivé : l’attestation se fera à partir du '.$this->date($stay->start_date).'.');
        }

        return [
            'locataire' => $stay->person->fullName(),
            'chambre' => (string) $stay->currentOccupation?->room->number,
            'arrivee' => $this->date($stay->start_date),
            'sejour' => $this->period($stay, $today, $stay->billing_day),
            'loyer' => Money::formatFull((int) ($stay->rentOn($today) ?? $stay->rents->first())?->amount_cents),
        ];
    }

    /** « Séjour d'un mois renouvelable, période en cours : du 6 janvier au 5 février 2027 » */
    private function period(Stay $stay, CarbonImmutable $today, int $jour): string
    {
        // Les dates de sa facture ; à la reprise d'un locataire, la première n'arrive qu'à l'échéance suivante
        $facture = $stay->invoices->first(fn (Invoice $invoice): bool => $invoice->kind === InvoiceKind::Rent && $invoice->cancelled_at === null
            && $invoice->period_start->lte($today) && $invoice->period_end->gte($today));
        $calculee = BillingPeriod::containing($today, $jour);
        $debut = $facture->period_start ?? $calculee->start->max($stay->start_date);
        $fin = $facture->period_end ?? $calculee->end;

        // Départ prévu avant la fin : le séjour ne se renouvellera pas
        $depart = $stay->planned_end_date;
        if ($depart !== null && $depart->gte($today) && $depart->lte($fin)) {
            return 'Séjour en cours, '.$this->span($debut, $depart);
        }

        return 'Séjour d’un mois renouvelable, période en cours : '.$this->span($debut, $fin);
    }

    private function span(CarbonImmutable $debut, CarbonImmutable $fin): string
    {
        return 'du '.$debut->locale('fr')->isoFormat($debut->year === $fin->year ? 'Do MMMM' : 'Do MMMM YYYY').' au '.$this->date($fin);
    }

    private function date(CarbonImmutable $date): string
    {
        return $date->locale('fr')->isoFormat('Do MMMM YYYY');
    }
}
