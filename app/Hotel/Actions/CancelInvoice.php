<?php

namespace App\Hotel\Actions;

use App\Activity\Actions\LogActivity;
use App\Hotel\HotelRuleException;
use App\Hotel\Models\Invoice;
use App\Hotel\Models\Stay;
use Illuminate\Support\Facades\DB;

/**
 * Annulation simple (pas d'avoir) : la facture garde son numéro, sa date et son motif. L'argent déjà reçu
 * dessus redevient un trop-perçu, affiché au patron.
 */
class CancelInvoice
{
    public function __construct(
        private readonly AllocatePayments $allocatePayments,
        private readonly LogActivity $logActivity,
    ) {}

    public function handle(Invoice $invoice, string $reason): void
    {
        if (trim($reason) === '') {
            throw new HotelRuleException('Dites pourquoi vous annulez cette facture.');
        }

        DB::transaction(function () use ($invoice, $reason): void {
            $stay = Stay::query()->lockForUpdate()->findOrFail($invoice->stay_id);
            $invoice = Invoice::findOrFail($invoice->id);
            if ($invoice->cancelled_at !== null) {
                throw new HotelRuleException('Cette facture est déjà annulée.');
            }

            $invoice->update(['cancelled_at' => now(), 'cancel_reason' => trim($reason)]);
            $this->allocatePayments->handle($stay);
            // Le motif, texte libre, reste sur la facture : il pourrait contenir une information personnelle
            $this->logActivity->handle('hotel.facture.annulee', $invoice, after: ['number' => $invoice->number]);
        });
    }
}
