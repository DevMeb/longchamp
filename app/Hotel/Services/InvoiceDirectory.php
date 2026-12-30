<?php

namespace App\Hotel\Services;

use App\Hotel\Enums\InvoiceKind;
use App\Hotel\Enums\PayerKind;
use App\Hotel\Enums\StayStatus;
use App\Hotel\Models\Deposit;
use App\Hotel\Models\Invoice;
use App\Hotel\Models\InvoiceLine;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/** Données des écrans Factures. */
class InvoiceDirectory
{
    private const array RELATIONS = [
        'lines', 'allocations.payment', 'stay.person', 'stay.occupations.room.zone',
        'stay.invoices.lines', 'stay.invoices.allocations.payment', 'stay.payments.allocations.invoice', 'stay.payments.refunds', 'stay.cafStatuses',
    ];

    public function __construct(private readonly TenantDirectory $tenants) {}

    /**
     * Factures dont l'échéance tombe dans un mois. Sur le mois en cours s'ajoutent toutes les autres impayées :
     * une dette ne doit pas se cacher dans un mois passé, ni les loyers du 1er dans le mois suivant.
     *
     * @return array<string, mixed>
     */
    public function month(string $mois): array
    {
        $ceMois = HotelCalendar::today()->startOfMonth();
        $debut = preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $mois) === 1 ? CarbonImmutable::parse("{$mois}-01", 'UTC') : $ceMois;

        $factures = Invoice::with(self::RELATIONS)
            ->unless($debut->equalTo($ceMois), fn (Builder $query) => $query->whereDate('due_date', '>=', $debut)->whereDate('due_date', '<=', $debut->endOfMonth()))
            ->orderBy('due_date')->orderBy('id')->get()
            ->filter(fn (Invoice $f): bool => $f->due_date->isSameMonth($debut) || $f->remaining() > 0)
            ->map(fn (Invoice $f): array => [...$this->tenants->invoiceRow($f), 'ancienne' => $f->due_date->lt($debut), 'a_venir' => $f->due_date->gt($debut->endOfMonth())]);

        return [
            'mois' => ucfirst($debut->locale('fr')->isoFormat('MMMM YYYY')),
            'precedent' => $debut->subMonth()->format('Y-m'),
            'suivant' => $debut->addMonth()->format('Y-m'),
            'pas_payees' => $factures->whereIn('etat', ['retard', 'a_payer', 'caf'])->values()->all(),
            'payees' => $factures->where('etat', 'payee')->values()->all(),
            'annulees' => $factures->where('etat', 'annulee')->values()->all(),
            // Pour le comptable : à part, une caution n'est pas une recette. Les annulés expliquent les numéros manquants
            'depots' => Deposit::with('stay.person', 'stay.occupations.room')->whereNotNull('number')->orderBy('id')->get()
                ->filter(fn (Deposit $depot): bool => $depot->received_on === null && $depot->cancelled_at === null
                    // Pas encore payés : sur le mois en cours, comme les factures
                    ? $debut->equalTo($ceMois)
                    : ($depot->received_on ?? $depot->cancelled_at?->setTimezone(config('site.timezone')))?->format('Y-m') === $debut->format('Y-m'))->values()
                ->map(fn (Deposit $depot): array => $this->tenants->depositRow($depot))->all(),
        ];
    }

    /** @return array<string, mixed> */
    public function describe(Invoice $invoice): array
    {
        $invoice->load(self::RELATIONS);
        $parCaf = $invoice->paid(PayerKind::Caf);
        $refaite = $invoice->cancelled_at === null || $invoice->kind === InvoiceKind::Extra ? null : Invoice::valid()
            ->where('stay_id', $invoice->stay_id)->where('kind', $invoice->kind)->whereDate('period_start', $invoice->period_start)->first();

        return [
            ...$this->tenants->invoiceRow($invoice),
            'sejour' => $invoice->stay_id,
            'fichier' => $invoice->fileTitle(),
            // Le PDF déjà chargé par l'écran ne vaut que pour cette version
            'version' => (int) ($invoice->print_data['version'] ?? 1),
            'tuteur' => $invoice->guardianToSend(),
            'present' => $invoice->stay->status === StayStatus::Active,
            'prenom' => $invoice->stay->person->first_name,
            'libelle' => $invoice->kind === InvoiceKind::Rent ? 'Loyer' : 'Montant',
            // Facture divers : ce qui est facturé, ligne par ligne
            'lignes' => $invoice->kind !== InvoiceKind::Extra ? [] : $invoice->lines->map(fn (InvoiceLine $ligne): array => ['libelle' => $ligne->label.($ligne->quantity > 1 ? " × {$ligne->quantity}" : ''), 'cents' => $ligne->amount_cents])->all(),
            'remarque' => $invoice->note,
            'locataire_cents' => $invoice->paid() - $parCaf,
            'divers' => $invoice->kind === InvoiceKind::Extra,
            'corrigeable' => $invoice->kind !== InvoiceKind::Extra && $invoice->cancelled_at === null && $invoice->paid() === 0,
            'annulee_le' => $invoice->cancelled_at === null ? null : FrenchDates::full($invoice->cancelled_at->setTimezone(config('site.timezone'))),
            'motif' => $invoice->cancel_reason,
            'refaite' => $refaite === null ? null : ['id' => $refaite->id, 'numero' => $refaite->number],
        ];
    }
}
