<?php

namespace App\Hotel\Actions;

use App\Activity\Actions\LogActivity;
use App\Hotel\Jobs\ArchiveInvoicePdf;
use App\Hotel\Models\Invoice;
use App\Hotel\Models\Stay;
use App\Hotel\Services\HotelDocuments;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Réédite les factures émises avant le cumul et le RIB : même numéro, montants à jour, nouvelle version du
 * PDF ; l'ancienne reste archivée. Relançable : une facture au nouveau format est sautée.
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

            $version = (int) ($invoice->print_data['version'] ?? 1) + 1;
            $invoice->update(['print_data' => $this->documents->invoiceData($invoice, $version)]);
            $this->logActivity->handle('hotel.facture.reeditee', $invoice, after: ['version' => $version]);
            ArchiveInvoicePdf::dispatch($invoice)->afterCommit();
        });
    }

    private function isOutdated(Invoice $invoice): bool
    {
        return ! isset($invoice->print_data['situation_le']);
    }
}
