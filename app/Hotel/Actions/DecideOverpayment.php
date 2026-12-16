<?php

namespace App\Hotel\Actions;

use App\Activity\Actions\LogActivity;
use App\Hotel\Enums\OverpaymentDecision;
use App\Hotel\Enums\PaymentMethod;
use App\Hotel\HotelRuleException;
use App\Hotel\Models\Payment;
use App\Hotel\Models\Refund;
use App\Hotel\Models\Stay;
use App\Hotel\Services\HotelCalendar;
use Illuminate\Support\Facades\DB;

/**
 * Choix du patron pour tout l'argent en trop d'un séjour : le déduire de la suite, ou le rendre. Le choix
 * porte sur le montant du jour : de l'argent libéré plus tard (facture annulée) demandera un nouveau choix.
 */
class DecideOverpayment
{
    public function __construct(
        private readonly AllocatePayments $allocatePayments,
        private readonly LogActivity $logActivity,
    ) {}

    /** $expectedCents : montant affiché au patron. S'il a changé entre-temps, rien n'est fait. */
    public function handle(Stay $stay, OverpaymentDecision $decision, int $expectedCents, PaymentMethod $method = PaymentMethod::Cash): void
    {
        DB::transaction(function () use ($stay, $decision, $expectedCents, $method): void {
            $stay = Stay::query()->lockForUpdate()->findOrFail($stay->id);
            $payments = $stay->payments()->valid()->with(Payment::POUR_CALCULS)->get()
                ->filter(fn (Payment $payment): bool => $payment->surplus() > 0);
            $total = (int) $payments->sum(fn (Payment $payment): int => $payment->surplus());

            if ($total === 0 || $total !== $expectedCents) {
                throw new HotelRuleException('Le trop-perçu a changé. Regardez la fiche et recommencez.');
            }

            foreach ($payments as $payment) {
                $enTrop = $payment->surplus();
                if ($decision === OverpaymentDecision::Refunded) {
                    Refund::create([
                        'stay_id' => $stay->id,
                        'payment_id' => $payment->id,
                        'amount_cents' => $enTrop,
                        'method' => $method,
                        'refunded_on' => HotelCalendar::today(),
                        'reason' => Refund::TROP_PERCU,
                    ]);
                }
                $payment->update([
                    'overpayment_decision' => $decision,
                    'kept_cents' => $decision === OverpaymentDecision::Keep ? $enTrop : 0,
                ]);
            }

            $this->allocatePayments->handle($stay);
            $this->logActivity->handle('hotel.trop_percu.'.$decision->value, $stay, after: ['amount_cents' => $total]);
        });
    }
}
