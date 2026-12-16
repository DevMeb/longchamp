<?php

namespace App\Hotel\Actions;

use App\Activity\Actions\LogActivity;
use App\Hotel\HotelRuleException;
use App\Hotel\Models\Payment;
use App\Hotel\Models\Refund;
use App\Hotel\Models\Stay;
use Illuminate\Support\Facades\DB;

/** « Rendu » touché par erreur : l'argent redevient un trop-perçu, et le patron choisit à nouveau. */
class CancelRefund
{
    public function __construct(private readonly LogActivity $logActivity) {}

    public function handle(Refund $refund): void
    {
        DB::transaction(function () use ($refund): void {
            Stay::query()->lockForUpdate()->findOrFail($refund->stay_id);
            $refund = Refund::findOrFail($refund->id);
            if ($refund->cancelled_at !== null) {
                return;
            }
            if ($refund->reason === Refund::CAUTION) {
                throw new HotelRuleException('Cet argent vient de la caution : annulez le règlement de la caution.');
            }

            $refund->update(['cancelled_at' => now()]);
            Payment::whereKey($refund->payment_id)->update(['overpayment_decision' => null]);
            $this->logActivity->handle('hotel.remboursement.annule', $refund, $refund->only(['stay_id', 'payment_id', 'amount_cents', 'method']));
        });
    }
}
