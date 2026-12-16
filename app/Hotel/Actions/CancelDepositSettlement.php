<?php

namespace App\Hotel\Actions;

use App\Activity\Actions\LogActivity;
use App\Hotel\Enums\PayerKind;
use App\Hotel\HotelRuleException;
use App\Hotel\Models\Payment;
use App\Hotel\Models\Refund;
use App\Hotel\Models\Stay;
use Illuminate\Support\Facades\DB;

/** Caution réglée par erreur : elle redevient à régler, la dette et l'argent rendu reviennent comme avant. */
class CancelDepositSettlement
{
    public function __construct(
        private readonly AllocatePayments $allocatePayments,
        private readonly LogActivity $logActivity,
    ) {}

    public function handle(Stay $stay): void
    {
        DB::transaction(function () use ($stay): void {
            $stay = Stay::query()->lockForUpdate()->findOrFail($stay->id);
            $caution = $stay->deposit;
            if ($caution?->settlement === null) {
                throw new HotelRuleException('Cette caution n’est pas réglée.');
            }

            $gardes = $stay->payments()->whereNull('cancelled_at')->where('payer_kind', PayerKind::Deposit)->pluck('id');
            // Facture payée par la caution, annulée, puis son argent rendu : la rouvrir la ferait rendre deux fois
            if (Refund::whereIn('payment_id', $gardes)->whereNull('cancelled_at')->exists()) {
                throw new HotelRuleException('Une partie de cette caution a été rendue comme trop-perçu. Annulez d’abord cet argent rendu, dans « Ses paiements ».');
            }
            Payment::whereKey($gardes)->update(['cancelled_at' => now()]);
            Refund::where('stay_id', $stay->id)->whereNull('cancelled_at')->where('reason', Refund::CAUTION)->update(['cancelled_at' => now()]);
            $avant = ['settlement' => $caution->settlement->value, 'returned_cents' => $caution->returned_cents, 'kept_cents' => $caution->kept_cents];
            $caution->update(['settlement' => null, 'returned_cents' => null, 'kept_cents' => null, 'kept_reason' => null, 'settled_on' => null]);
            // Une avance gardée peut reprendre la place de la caution
            $this->allocatePayments->handle($stay);
            $this->logActivity->handle('hotel.caution.reglement_annule', $stay, $avant);
        });
    }
}
