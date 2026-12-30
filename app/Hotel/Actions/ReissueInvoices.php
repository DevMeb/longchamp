<?php

namespace App\Hotel\Actions;

use App\Activity\Actions\LogActivity;
use App\Hotel\Enums\StayStatus;
use App\Hotel\Jobs\ArchiveInvoicePdf;
use App\Hotel\Models\Invoice;
use App\Hotel\Models\Stay;
use App\Hotel\Services\HotelDocuments;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Refait le PDF d'une facture : même numéro, même total, montants à jour, nouvelle version ; l'ancienne reste
 * archivée. Pour les factures émises avant le cumul et le RIB, et après un changement de la part CAF.
 */
class ReissueInvoices
{
    public function __construct(
        private readonly HotelDocuments $documents,
        private readonly LogActivity $logActivity,
    ) {}

    /** @return Collection<int, Invoice> Factures valables à l'ancien format */
    public function pending(): Collection
    {
        return Invoice::valid()->orderBy('id')->get()->filter($this->isOutdated(...))->values();
    }

    public function handle(Invoice $invoice): void
    {
        DB::transaction(function () use ($invoice): void {
            Stay::query()->lockForUpdate()->findOrFail($invoice->stay_id);
            $invoice->refresh();
            if ($invoice->cancelled_at !== null || ! $this->isOutdated($invoice)) {
                return;
            }

            $this->reissue($invoice, $this->documents->invoiceData($invoice, $this->nextVersion($invoice)));
        });
    }

    /**
     * Factures ouvertes d'un séjour dont la part CAF ou la somme à payer n'est plus celle imprimée. À appeler dans
     * une transaction, séjour verrouillé.
     *
     * @return list<string> Numéros des factures refaites
     */
    public function updateAmounts(Stay $stay): array
    {
        $refaites = [];
        foreach ($stay->invoices()->valid()->with(Invoice::POUR_CALCULS)->get() as $invoice) {
            if ($invoice->remaining() <= 0) {
                continue;
            }
            $donnees = $this->documents->invoiceData($invoice, $this->nextVersion($invoice));
            if ($donnees['a_payer'] !== ($invoice->print_data['a_payer'] ?? null) || $donnees['attendu_caf'] !== ($invoice->print_data['attendu_caf'] ?? null)) {
                $this->reissue($invoice, $donnees);
                $refaites[] = $invoice->number;
            }
        }

        return $refaites;
    }

    /**
     * Réservation : la facture envoyée « à payer » suit le paiement du premier loyer. Rien si elle est à jour ou si
     * la personne est déjà entrée. À appeler dans une transaction, séjour verrouillé.
     */
    public function followPayment(Stay $stay): void
    {
        if ($stay->status !== StayStatus::Planned) {
            return;
        }
        foreach ($stay->invoices()->valid()->get() as $invoice) {
            $donnees = $this->documents->invoiceData($invoice, $this->nextVersion($invoice));
            if ($donnees['reste'] !== ($invoice->print_data['reste'] ?? null)) {
                $this->reissue($invoice, $donnees);
            }
        }
    }

    private function nextVersion(Invoice $invoice): int
    {
        return (int) ($invoice->print_data['version'] ?? 1) + 1;
    }

    /** @param  array<string, mixed>  $donnees */
    private function reissue(Invoice $invoice, array $donnees): void
    {
        $invoice->update(['print_data' => $donnees]);
        $this->logActivity->handle('hotel.facture.reeditee', $invoice, after: ['version' => $donnees['version']]);
        ArchiveInvoicePdf::dispatch($invoice)->afterCommit();
    }

    private function isOutdated(Invoice $invoice): bool
    {
        return ! isset($invoice->print_data['situation_le']);
    }
}
