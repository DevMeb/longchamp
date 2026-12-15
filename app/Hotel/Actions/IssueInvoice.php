<?php

namespace App\Hotel\Actions;

use App\Hotel\Enums\InvoiceKind;
use App\Hotel\Jobs\ArchiveInvoicePdf;
use App\Hotel\Models\Invoice;
use App\Hotel\Models\Stay;
use App\Hotel\Services\HotelCalendar;
use App\Hotel\Services\HotelDocuments;
use App\Numbering\Actions\TakeNextNumber;
use Carbon\CarbonImmutable;

/**
 * Émet une facture : numéro (année du début de la période), lignes, PDF archivé après la transaction.
 * À appeler dans une transaction, séjour verrouillé.
 */
class IssueInvoice
{
    public function __construct(
        private readonly TakeNextNumber $takeNextNumber,
        private readonly AllocatePayments $allocatePayments,
        private readonly HotelDocuments $documents,
    ) {}

    /** @param  list<array{label: string, amount_cents: int}>  $lignes */
    public function handle(Stay $stay, InvoiceKind $kind, CarbonImmutable $debut, CarbonImmutable $fin, array $lignes): Invoice
    {
        $invoice = Invoice::create([
            'number' => $this->takeNextNumber->handle('facture', $debut->year),
            'stay_id' => $stay->id,
            'kind' => $kind,
            'period_start' => $debut,
            'period_end' => $fin,
            'issue_date' => HotelCalendar::today(),
            'due_date' => $debut,
        ]);
        foreach ($lignes as $ligne) {
            $invoice->lines()->create([...$ligne, 'quantity' => 1, 'unit_price_cents' => $ligne['amount_cents']]);
        }

        $this->allocatePayments->handle($stay);
        $invoice->update(['print_data' => $this->documents->invoiceData($invoice, version: 1)]);
        ArchiveInvoicePdf::dispatch($invoice)->afterCommit();

        return $invoice;
    }
}
