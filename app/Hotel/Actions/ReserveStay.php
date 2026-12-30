<?php

namespace App\Hotel\Actions;

use App\Activity\Actions\LogActivity;
use App\Hotel\Enums\CafStatus;
use App\Hotel\Enums\StayStatus;
use App\Hotel\HotelRuleException;
use App\Hotel\Models\Deposit;
use App\Hotel\Models\Person;
use App\Hotel\Models\Room;
use App\Hotel\Models\Stay;
use App\Hotel\Services\HotelCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * « Réserver » : la chambre est tenue, la facture du premier loyer et la demande de dépôt de garantie sont faites,
 * à payer. Personne n'est encore entré : EnterReservedStay le fait, une fois tout payé.
 */
class ReserveStay
{
    /** Au-delà, c'est une erreur de date. */
    public const int JOURS = 92;

    public function __construct(
        private readonly OpenStay $openStay,
        private readonly CreateDueInvoices $createDueInvoices,
        private readonly IssueDepositRequest $issueDepositRequest,
        private readonly LogActivity $logActivity,
    ) {}

    public function handle(Room $room, Person $person, int $occupants, int $rentCents, CarbonImmutable $startDate, CafStatus $caf, int $depositCents): Stay
    {
        $today = HotelCalendar::today();
        if ($depositCents <= 0) {
            throw new HotelRuleException('Il faut une caution : écrivez son montant.');
        }
        if ($startDate->lt($today) || $startDate->gt($today->addDays(self::JOURS))) {
            throw new HotelRuleException('On réserve pour aujourd’hui ou pour les trois prochains mois.');
        }

        return DB::transaction(function () use ($room, $person, $occupants, $rentCents, $startDate, $caf, $depositCents): Stay {
            $stay = $this->openStay->handle($room, $person, $occupants, $rentCents, $startDate, $startDate->day, $startDate, $caf, status: StayStatus::Planned);
            $this->issueDepositRequest->handle(Deposit::create(['stay_id' => $stay->id, 'amount_cents' => $depositCents]));
            $this->createDueInvoices->first($stay);
            $this->logActivity->handle('hotel.reservation.faite', $stay, after: [
                'room_id' => $room->id, 'start_date' => $startDate->toDateString(), 'rent_cents' => $rentCents, 'deposit_cents' => $depositCents,
            ]);

            return $stay->refresh();
        });
    }
}
