<?php

namespace App\Hotel\Actions;

use App\Activity\Actions\LogActivity;
use App\Hotel\HotelRuleException;
use App\Hotel\Jobs\ArchiveInvoicePdf;
use App\Hotel\Models\Invoice;
use App\Hotel\Models\Stay;
use Illuminate\Support\Facades\DB;

/** Corrige une facture d'une seule ligne tant que personne n'a rien payé dessus. Une nouvelle version du PDF est archivée. */
class CorrectInvoice
{
    public function __construct(
        private readonly AllocatePayments $allocatePayments,
        private readonly LogActivity $logActivity,
    ) {}

    public function handle(Invoice $invoice, int $amountCents, ?string $label = null): void
    {
        if ($amountCents <= 0) {
            throw new HotelRuleException('Le montant doit être plus grand que zéro.');
        }

        DB::transaction(function () use ($invoice, $amountCents, $label): void {
            $stay = Stay::query()->lockForUpdate()->findOrFail($invoice->stay_id);
            $invoice = Invoice::with(Invoice::POUR_CALCULS)->findOrFail($invoice->id);

            if ($invoice->cancelled_at !== null) {
                throw new HotelRuleException('Cette facture est annulée.');
            }
            if ($invoice->paid() > 0) {
                throw new HotelRuleException('Un paiement est déjà enregistré sur cette facture : son montant ne se change plus.');
            }

            $ligne = $invoice->lines->sole();
            $avant = $ligne->only(['label', 'amount_cents']);
            $ligne->update(['label' => $label ?? $ligne->label, 'unit_price_cents' => $amountCents, 'amount_cents' => $amountCents]);
            if (! $ligne->wasChanged()) {
                return;
            }

            $this->allocatePayments->handle($stay);
            $this->logActivity->handle('hotel.facture.corrigee', $invoice, $avant, $ligne->only(['label', 'amount_cents']));
            ArchiveInvoicePdf::dispatch($invoice, nouvelleVersion: true)->afterCommit();
        });
    }
}
