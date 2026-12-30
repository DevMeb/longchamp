<?php

namespace App\Hotel\Actions;

use App\Activity\Actions\LogActivity;
use App\Hotel\Enums\PayerKind;
use App\Hotel\HotelRuleException;
use App\Hotel\Models\Payment;
use App\Hotel\Models\Stay;
use Illuminate\Support\Facades\DB;

/** « Je me suis trompé » : le paiement reste visible mais ne compte plus, le solde revient à sa valeur d'avant. */
class CancelPayment
{
    public function __construct(
        private readonly AllocatePayments $allocatePayments,
        private readonly LogActivity $logActivity,
        private readonly ReissueInvoices $reissueInvoices,
    ) {}

    public function handle(Payment $payment): void
    {
        DB::transaction(function () use ($payment): void {
            $stay = Stay::query()->lockForUpdate()->findOrFail($payment->stay_id);
            $payment = Payment::with('refunds')->findOrFail($payment->id);

            if ($payment->cancelled_at !== null) {
                return;
            }
            if ($payment->payer_kind === PayerKind::Deposit) {
                throw new HotelRuleException('Cet argent vient de la caution : annulez le règlement de la caution.');
            }
            if ($payment->refunds->whereNull('cancelled_at')->isNotEmpty()) {
                throw new HotelRuleException('Une partie de ce paiement a déjà été rendue : il ne peut plus être annulé.');
            }

            $payment->update(['cancelled_at' => now()]);
            // L'argent gardé pour la suite peut prendre la place du paiement annulé
            $this->allocatePayments->handle($stay);
            $this->reissueInvoices->followPayment($stay);
            $this->logActivity->handle('hotel.paiement.annule', $payment, $payment->only(['stay_id', 'payer_kind', 'amount_cents', 'method', 'receipt_number']));
        });
    }
}
