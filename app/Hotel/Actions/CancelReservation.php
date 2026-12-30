<?php

namespace App\Hotel\Actions;

use App\Activity\Actions\LogActivity;
use App\Hotel\Enums\DepositSettlement;
use App\Hotel\Enums\OverpaymentDecision;
use App\Hotel\Enums\PaymentMethod;
use App\Hotel\Enums\StayStatus;
use App\Hotel\HotelRuleException;
use App\Hotel\Models\Invoice;
use App\Hotel\Models\Stay;
use App\Hotel\Services\HotelCalendar;
use Illuminate\Support\Facades\DB;

/**
 * « Annuler la réservation » : la chambre est libre, la facture et la demande de dépôt de garantie sont annulées
 * (leurs numéros restent pris). L'argent déjà reçu a vraiment existé : il est noté rendu, jamais effacé.
 */
class CancelReservation
{
    public const string MOTIF = 'Réservation annulée';

    public function __construct(
        private readonly CancelInvoice $cancelInvoice,
        private readonly DecideOverpayment $decideOverpayment,
        private readonly SettleDeposit $settleDeposit,
        private readonly ForgetIdentityPhoto $forgetIdentityPhoto,
        private readonly LogActivity $logActivity,
    ) {}

    /** $method : comment le loyer déjà payé est rendu. La caution, reçue en espèces, est rendue en espèces. */
    public function handle(Stay $stay, PaymentMethod $method = PaymentMethod::Cash): void
    {
        DB::transaction(function () use ($stay, $method): void {
            $stay = Stay::query()->lockForUpdate()->findOrFail($stay->id);
            if ($stay->status !== StayStatus::Planned) {
                throw new HotelRuleException('Cette réservation est terminée.');
            }

            $stay->invoices()->valid()->get()->each(fn (Invoice $invoice) => $this->cancelInvoice->handle($invoice, self::MOTIF));
            $loyerRecu = $stay->load('payments.allocations.invoice', 'payments.refunds')->credit();
            if ($loyerRecu > 0) {
                $this->decideOverpayment->handle($stay, OverpaymentDecision::Refunded, $loyerRecu, $method);
            }
            $cautionRecue = $stay->deposit?->received_on !== null;
            if ($cautionRecue) {
                $this->settleDeposit->handle($stay, DepositSettlement::Returned, PaymentMethod::Cash);
            } else {
                $stay->deposit?->update(['cancelled_at' => now()]);
            }

            // Occupation de zéro jour, jamais dans le futur : la chambre peut être relouée tout de suite
            $occupation = $stay->occupations()->sole();
            $jour = $occupation->from_date->min(HotelCalendar::today());
            $occupation->update(['from_date' => $jour, 'to_date' => $jour]);
            $stay->update(['status' => StayStatus::Cancelled, 'end_date' => $jour]);
            $this->forgetIdentityPhoto->handle($stay->person);
            $this->logActivity->handle('hotel.reservation.annulee', $stay, after: ['loyer_rendu_cents' => $loyerRecu, 'caution_rendue' => $cautionRecue]);
        });
    }
}
