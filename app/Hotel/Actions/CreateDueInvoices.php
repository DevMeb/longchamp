<?php

namespace App\Hotel\Actions;

use App\Hotel\Enums\InvoiceKind;
use App\Hotel\Enums\StayKind;
use App\Hotel\Enums\StayStatus;
use App\Hotel\Models\Stay;
use App\Hotel\Models\StayRoom;
use App\Hotel\Services\BillingPeriod;
use App\Hotel\Services\HotelCalendar;
use App\Settings\Models\Establishment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Crée les factures de loyer d'un séjour dont l'échéance arrive (délai réglable, 5 jours). Relançable :
 * une période déjà facturée est sautée, même annulée (la refaire est un geste du patron), et les nuits
 * manquées sont rattrapées.
 */
class CreateDueInvoices
{
    public function __construct(private readonly IssueInvoice $issueInvoice) {}

    /** @return int Nombre de factures créées */
    public function handle(Stay $stay): int
    {
        return DB::transaction(function () use ($stay): int {
            $stay = Stay::query()->lockForUpdate()->findOrFail($stay->id);
            if ($stay->status !== StayStatus::Active || $stay->kind !== StayKind::Monthly || $stay->billing_day === null) {
                return 0;
            }

            $limite = HotelCalendar::today()->addDays(Establishment::current()->invoice_lead_days);
            $dejaFaites = $stay->invoices()->where('kind', InvoiceKind::Rent)->get()
                ->map(fn ($invoice): string => $invoice->period_start->toDateString())->flip();

            $creees = 0;
            for ($index = 0; ; $index++) {
                $periode = BillingPeriod::at($stay->billing_starts_on, $stay->billing_day, $index);
                // À l'arrivée, la première facture est créée tout de suite, même pour dans quelques jours.
                // Un locataire repris (facturé à partir de sa prochaine échéance) suit le délai normal.
                $arrivee = $index === 0 && $stay->billing_starts_on->equalTo($stay->start_date);
                if (! $arrivee && $periode->start->gt($limite)) {
                    break;
                }
                // Départ annoncé : pas de facture pour une période qui commencerait après. Si la date passe sans
                // sortie, la facturation reprend d'elle-même.
                if (! $arrivee && $stay->planned_end_date?->gte(HotelCalendar::today()) && $periode->start->gte($stay->planned_end_date)) {
                    break;
                }
                if (! $dejaFaites->has($periode->start->toDateString())) {
                    $this->issue($stay, $periode);
                    $creees++;
                }
            }

            return $creees;
        });
    }

    /** Réservation : la première facture seulement, à payer avant d'entrer. À appeler dans une transaction, séjour verrouillé. */
    public function first(Stay $stay): void
    {
        $this->issue($stay, BillingPeriod::at($stay->billing_starts_on, (int) $stay->billing_day, 0));
    }

    private function issue(Stay $stay, BillingPeriod $periode): void
    {
        $loyer = $stay->rentOn($periode->start) ?? throw new LogicException("Séjour {$stay->id} sans loyer au {$periode->start->toDateString()}.");

        $this->issueInvoice->handle($stay, InvoiceKind::Rent, $periode->start, $periode->end, [[
            'label' => $this->label($stay, $periode->start, $periode->end),
            'amount_cents' => $loyer->amount_cents,
        ]]);
    }

    /** « Loyer chambre 4 · du 12 janvier au 11 février 2027 » : la chambre occupée au début de la période. */
    public function label(Stay $stay, CarbonImmutable $debut, CarbonImmutable $fin): string
    {
        $occupations = $stay->occupations()->with('room')->orderBy('from_date')->orderBy('id')->get();
        $occupation = $occupations->last(fn (StayRoom $ligne): bool => $ligne->from_date->lte($debut)) ?? $occupations->first();
        $format = $debut->year === $fin->year ? 'Do MMMM' : 'Do MMMM YYYY';

        return 'Loyer chambre '.$occupation?->room->number.' · du '.$debut->locale('fr')->isoFormat($format).' au '.$fin->locale('fr')->isoFormat('Do MMMM YYYY');
    }
}
