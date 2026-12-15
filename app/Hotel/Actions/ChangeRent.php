<?php

namespace App\Hotel\Actions;

use App\Activity\Actions\LogActivity;
use App\Hotel\Enums\InvoiceKind;
use App\Hotel\HotelRuleException;
use App\Hotel\Models\Invoice;
use App\Hotel\Models\Stay;
use App\Hotel\Services\BillingPeriod;
use App\Hotel\Services\HotelCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Nouveau loyer à partir de la prochaine période : jamais sur la période en cours, jamais de prorata. Si la
 * prochaine facture existe déjà et que personne n'a rien payé dessus, elle est corrigée ; si elle est payée,
 * le changement attend la suivante.
 */
class ChangeRent
{
    public function __construct(
        private readonly CorrectInvoice $correctInvoice,
        private readonly CreateDueInvoices $createDueInvoices,
        private readonly LogActivity $logActivity,
    ) {}

    /** Date à laquelle un changement demandé « à partir du » s'appliquera vraiment (affichée au patron). */
    public function effectiveDate(Stay $stay, ?CarbonImmutable $from = null): CarbonImmutable
    {
        $demain = HotelCalendar::today()->addDay();
        $from = $from === null || $from->lt($demain) ? $demain : $from;
        $factures = $this->validRentInvoices($stay);

        for ($index = 0; ; $index++) {
            $debut = BillingPeriod::at($stay->billing_starts_on, (int) $stay->billing_day, $index)->start;
            $facture = $factures[$debut->toDateString()] ?? null;
            if ($debut->gte($from) && ($facture === null || $facture->paid() === 0)) {
                return $debut;
            }
        }
    }

    /** @return CarbonImmutable Date d'application */
    public function handle(Stay $stay, int $rentCents, int $occupants, ?CarbonImmutable $from = null): CarbonImmutable
    {
        if ($rentCents <= 0) {
            throw new HotelRuleException('Le loyer doit être plus grand que zéro.');
        }
        if ($from?->gt(HotelCalendar::today()->addYear())) {
            throw new HotelRuleException('Cette date est trop éloignée.');
        }

        return DB::transaction(function () use ($stay, $rentCents, $occupants, $from): CarbonImmutable {
            $stay = Stay::query()->lockForUpdate()->findOrFail($stay->id);
            $maximum = $stay->currentOccupation?->room->max_occupants ?? throw new HotelRuleException('Ce locataire est parti.');
            if ($occupants < 1 || $occupants > $maximum) {
                throw new HotelRuleException("Pas plus de {$maximum} personnes dans une chambre.");
            }

            $debut = $this->effectiveDate($stay, $from);
            $avant = $stay->rentOn($debut)?->only(['amount_cents', 'occupants']);

            // Un changement déjà prévu pour plus tard est remplacé par celui-ci
            $stay->rents()->whereDate('effective_from', '>=', $debut)->delete();
            $stay->rents()->create(['amount_cents' => $rentCents, 'unit' => 'month', 'occupants' => $occupants, 'effective_from' => $debut]);
            $this->logActivity->handle('hotel.sejour.loyer', $stay, $avant, [
                'amount_cents' => $rentCents, 'occupants' => $occupants, 'effective_from' => $debut->toDateString(),
            ]);

            $this->refreshUnpaidInvoices($stay->refresh(), $debut);

            return $debut;
        });
    }

    /** Remet à jour montant et chambre des factures de loyer à venir que personne n'a commencé à payer. */
    public function refreshUnpaidInvoices(Stay $stay, CarbonImmutable $debut): void
    {
        foreach ($this->validRentInvoices($stay) as $invoice) {
            $loyer = $stay->rentOn($invoice->period_start);
            if ($invoice->period_start->gte($debut) && $invoice->paid() === 0 && $loyer !== null) {
                $this->correctInvoice->handle($invoice, $loyer->amount_cents, $this->createDueInvoices->label($stay, $invoice->period_start, $invoice->period_end));
            }
        }
    }

    /** @return array<string, Invoice> Factures de loyer valables, par date de début */
    private function validRentInvoices(Stay $stay): array
    {
        return $stay->invoices()->valid()->where('kind', InvoiceKind::Rent)->with(Invoice::POUR_CALCULS)->get()
            ->keyBy(fn (Invoice $invoice): string => $invoice->period_start->toDateString())
            ->all();
    }
}
