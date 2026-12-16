<?php

namespace App\Hotel\Actions;

use App\Activity\Actions\LogActivity;
use App\Hotel\Enums\DepositSettlement;
use App\Hotel\Enums\PaymentMethod;
use App\Hotel\Enums\StayStatus;
use App\Hotel\HotelRuleException;
use App\Hotel\Models\Invoice;
use App\Hotel\Models\Payment;
use App\Hotel\Models\PaymentAllocation;
use App\Hotel\Models\Refund;
use App\Hotel\Models\Stay;
use App\Hotel\Services\DeparturePlan;
use App\Hotel\Services\HotelCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * « Oui, il sort » : aujourd'hui ou à une date passée. Factures à venir annulées, caution réglée (ou laissée
 * pour plus tard), chambre libre. Tout ou rien ; ReopenStay défait.
 */
class CheckOut
{
    public const string MOTIF = 'Départ du locataire';

    public function __construct(
        private readonly CancelInvoice $cancelInvoice,
        private readonly SettleDeposit $settleDeposit,
        private readonly LogActivity $logActivity,
    ) {}

    /** $deposit vide = caution réglée plus tard (ou pas de caution). $refundPrepaid : à dire si un mois à venir est déjà payé. */
    public function handle(
        Stay $stay,
        CarbonImmutable $end,
        ?DepositSettlement $deposit,
        PaymentMethod $refundMethod,
        int $keptCents = 0,
        ?string $keptReason = null,
        ?bool $refundPrepaid = null,
    ): void {
        if ($end->gt(HotelCalendar::today())) {
            throw new HotelRuleException('Faites la sortie le jour du départ. D’ici là, notez un départ prévu.');
        }

        DB::transaction(function () use ($stay, $end, $deposit, $refundMethod, $keptCents, $keptReason, $refundPrepaid): void {
            $stay = Stay::query()->lockForUpdate()->findOrFail($stay->id);
            if ($stay->status !== StayStatus::Active) {
                throw new HotelRuleException('Ce locataire est déjà parti.');
            }
            $occupation = $stay->currentOccupation ?? throw new HotelRuleException('Ce locataire n’a pas de chambre.');
            if ($end->lt($occupation->from_date)) {
                throw new HotelRuleException('Cette date est avant son arrivée dans la chambre.');
            }

            $plan = DeparturePlan::for($stay, $end);
            if ($plan->prepaid !== [] && $refundPrepaid === null) {
                throw new HotelRuleException('Un mois à venir est déjà payé : choisissez de le rembourser ou de le garder.');
            }
            foreach ($plan->toCancel as $invoice) {
                $this->cancelInvoice->handle($invoice, self::MOTIF);
            }
            if ($refundPrepaid) {
                foreach ($plan->prepaid as $invoice) {
                    $this->refund($stay, $invoice, $refundMethod);
                }
            }
            if ($deposit !== null) {
                $this->settleDeposit->handle($stay, $deposit, $refundMethod, $keptCents, $keptReason);
            }

            // Plus de loyer à venir : une avance gardée redevient de l'argent à rendre
            $stay->payments()->valid()->where('kept_cents', '>', 0)->update(['kept_cents' => 0, 'overpayment_decision' => null]);

            $occupation->update(['to_date' => $end]);
            $stay->update(['status' => StayStatus::Ended, 'end_date' => $end]);
            $this->logActivity->handle('hotel.sejour.sortie', $stay, after: ['end_date' => $end->toDateString(), 'room_id' => $occupation->room_id, 'refund_prepaid' => $refundPrepaid]);
        });
    }

    /** Mois payé d'avance et pas commencé : facture annulée, son argent rendu. */
    private function refund(Stay $stay, Invoice $invoice, PaymentMethod $method): void
    {
        $parts = PaymentAllocation::where('invoice_id', $invoice->id)->whereHas('payment', fn ($payment) => $payment->whereNull('cancelled_at'))->get();
        $this->cancelInvoice->handle($invoice, self::MOTIF);

        foreach ($parts as $part) {
            $cents = min($part->amount_cents, Payment::with(Payment::POUR_CALCULS)->findOrFail($part->payment_id)->surplus());
            if ($cents > 0) {
                Refund::create([
                    'stay_id' => $stay->id, 'payment_id' => $part->payment_id, 'amount_cents' => $cents,
                    'method' => $method, 'refunded_on' => HotelCalendar::today(), 'reason' => Refund::MOIS_PAYE_D_AVANCE,
                ]);
            }
        }
    }
}
