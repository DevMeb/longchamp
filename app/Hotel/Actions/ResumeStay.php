<?php

namespace App\Hotel\Actions;

use App\Activity\Actions\LogActivity;
use App\Hotel\Enums\CafStatus;
use App\Hotel\Enums\InvoiceKind;
use App\Hotel\Enums\OverpaymentDecision;
use App\Hotel\Enums\PayerKind;
use App\Hotel\Enums\PaymentMethod;
use App\Hotel\HotelRuleException;
use App\Hotel\Models\Deposit;
use App\Hotel\Models\Payment;
use App\Hotel\Models\Person;
use App\Hotel\Models\Room;
use App\Hotel\Models\Stay;
use App\Hotel\Services\BillingPeriod;
use App\Hotel\Services\HotelCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * « Elle est déjà là (avant l'appli) » : reprend un locataire présent. Ses mois passés ne sont pas
 * refacturés : ce qu'il doit déjà devient une seule facture de départ, et la facturation commence à sa
 * prochaine échéance.
 */
class ResumeStay
{
    public function __construct(
        private readonly OpenStay $openStay,
        private readonly IssueInvoice $issueInvoice,
        private readonly CreateDueInvoices $createDueInvoices,
        private readonly LogActivity $logActivity,
    ) {}

    /**
     * $openingBalanceCents : positif = ce qu'il doit déjà (versement CAF du mois passé compris), négatif = ce
     * qu'il a payé d'avance. $depositCents : caution déjà reçue (0 si inconnue). $usualCafCents : versement
     * habituel de la CAF, pour ne pas réclamer sa part au locataire avant le premier versement noté.
     */
    public function handle(
        Room $room,
        Person $person,
        int $occupants,
        int $rentCents,
        CarbonImmutable $startDate,
        int $billingDay,
        CafStatus $caf,
        int $openingBalanceCents,
        int $depositCents = 0,
        ?int $usualCafCents = null,
        int $openingCafDueCents = 0,
    ): Stay {
        $today = HotelCalendar::today();
        if ($startDate->gt($today)) {
            throw new HotelRuleException('Un locataire déjà là ne peut pas arriver dans le futur.');
        }
        if ($billingDay < 1 || $billingDay > 31) {
            throw new HotelRuleException('Le jour de paiement va de 1 à 31.');
        }
        if ($openingCafDueCents < 0 || $openingCafDueCents > max(0, $openingBalanceCents)) {
            throw new HotelRuleException('La part de la CAF ne peut pas dépasser ce qui est dû.');
        }
        if ($depositCents < 0) {
            throw new HotelRuleException('Ce montant ne peut pas être négatif.');
        }

        return DB::transaction(function () use ($room, $person, $occupants, $rentCents, $startDate, $billingDay, $caf, $openingBalanceCents, $depositCents, $usualCafCents, $openingCafDueCents, $today): Stay {
            $stay = $this->openStay->handle(
                $room, $person, $occupants, $rentCents, $startDate, $billingDay,
                BillingPeriod::nextDueDate($today, $billingDay), $caf, $openingBalanceCents,
            );

            $stay->update([
                'opening_caf_cents' => $caf === CafStatus::PaidToHotel ? $usualCafCents : null,
                'opening_caf_due_cents' => $caf === CafStatus::PaidToHotel ? $openingCafDueCents : 0,
            ]);

            if ($depositCents > 0) {
                Deposit::create(['stay_id' => $stay->id, 'amount_cents' => $depositCents, 'method' => PaymentMethod::Cash, 'received_on' => $startDate]);
            }
            if ($openingBalanceCents < 0) {
                // Avance : gardée d'office, elle règle la première facture créée (décision du 15/12/2026)
                Payment::create([
                    'stay_id' => $stay->id,
                    'payer_kind' => PayerKind::OpeningAdvance,
                    'amount_cents' => -$openingBalanceCents,
                    'received_on' => $today,
                    'overpayment_decision' => OverpaymentDecision::Keep,
                    'kept_cents' => -$openingBalanceCents,
                ]);
            }
            if ($openingBalanceCents > 0) {
                $this->issueInvoice->handle($stay, InvoiceKind::OpeningBalance, $today, $today, [[
                    'label' => 'Reste dû au '.$today->locale('fr')->isoFormat('Do MMMM YYYY').' (avant l’application)',
                    'amount_cents' => $openingBalanceCents,
                ]]);
            }
            $this->createDueInvoices->handle($stay);

            $this->logActivity->handle('hotel.sejour.reprise', $stay, after: [
                'room_id' => $room->id, 'start_date' => $startDate->toDateString(), 'rent_cents' => $rentCents,
                'billing_day' => $billingDay, 'opening_balance_cents' => $openingBalanceCents, 'opening_caf_cents' => $usualCafCents, 'opening_caf_due_cents' => $openingCafDueCents, 'deposit_cents' => $depositCents,
            ]);

            return $stay->refresh();
        });
    }
}
