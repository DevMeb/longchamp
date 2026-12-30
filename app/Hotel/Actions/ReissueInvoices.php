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

    /** @return Collection<int, Invoice> Factures valables à l'ancien format, ou payées sans que leur PDF le dise */
    public function pending(): Collection
    {
        return Invoice::valid()->with(Invoice::POUR_CALCULS)->orderBy('id')->get()->filter($this->isOutdated(...))->values();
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
     * Le PDF suit l'argent : entièrement payée, une facture porte « PAYÉE le … » pour le comptable ; un paiement
     * annulé la remet à payer. Un paiement partiel ne la refait pas (la suivante rappelle le reste dû), sauf pour une
     * réservation, dont la facture s'envoie avant l'entrée. À appeler dans une transaction, séjour verrouillé.
     */
    public function followPayments(Stay $stay): void
    {
        foreach ($stay->invoices()->valid()->whereNotNull('print_data')->with(Invoice::POUR_CALCULS)->get() as $invoice) {
            $payeeLe = $this->documents->paidOn($invoice);
            $partiel = $stay->status === StayStatus::Planned && $invoice->remaining() !== ($invoice->print_data['reste_cents'] ?? null);
            if ($partiel || $payeeLe !== ($invoice->print_data['payee_le'] ?? null)) {
                $this->reissue($invoice, $this->documents->invoiceData($invoice, $this->nextVersion($invoice)));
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
        return ! isset($invoice->print_data['situation_le'])
            || $this->documents->paidOn($invoice) !== ($invoice->print_data['payee_le'] ?? null);
    }
}
