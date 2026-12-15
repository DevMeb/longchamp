<?php

namespace App\Hotel\Actions;

use App\Activity\Actions\LogActivity;
use App\Hotel\Enums\CafStatus;
use App\Hotel\Enums\InvoiceKind;
use App\Hotel\Enums\PaymentMethod;
use App\Hotel\HotelRuleException;
use App\Hotel\Models\Deposit;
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

    /** $depositCents : caution déjà reçue avant l'application (0 si inconnue). */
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
    ): Stay {
        $today = HotelCalendar::today();
        if ($startDate->gt($today)) {
            throw new HotelRuleException('Un locataire déjà là ne peut pas arriver dans le futur.');
        }
        if ($billingDay < 1 || $billingDay > 31) {
            throw new HotelRuleException('Le jour de paiement va de 1 à 31.');
        }
        if ($openingBalanceCents < 0 || $depositCents < 0) {
            throw new HotelRuleException('Ce montant ne peut pas être négatif.');
        }

        return DB::transaction(function () use ($room, $person, $occupants, $rentCents, $startDate, $billingDay, $caf, $openingBalanceCents, $depositCents, $today): Stay {
            $stay = $this->openStay->handle(
                $room, $person, $occupants, $rentCents, $startDate, $billingDay,
                BillingPeriod::nextDueDate($today, $billingDay), $caf, $openingBalanceCents,
            );

            if ($depositCents > 0) {
                Deposit::create(['stay_id' => $stay->id, 'amount_cents' => $depositCents, 'method' => PaymentMethod::Cash, 'received_on' => $startDate]);
            }
            if ($openingBalanceCents > 0) {
                $this->issueInvoice->handle($stay, InvoiceKind::OpeningBalance, $today, $today, [[
                    'label' => 'Reste dû au '.$today->locale('fr')->isoFormat('D MMMM YYYY').' (avant l’application)',
                    'amount_cents' => $openingBalanceCents,
                ]]);
            }
            $this->createDueInvoices->handle($stay);

            $this->logActivity->handle('hotel.sejour.reprise', $stay, after: [
                'room_id' => $room->id, 'start_date' => $startDate->toDateString(), 'rent_cents' => $rentCents,
                'billing_day' => $billingDay, 'opening_balance_cents' => $openingBalanceCents, 'deposit_cents' => $depositCents,
            ]);

            return $stay->refresh();
        });
    }
}
