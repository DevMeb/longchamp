<?php

namespace App\Hotel\Actions;

use App\Activity\Actions\LogActivity;
use App\Hotel\HotelRuleException;
use App\Hotel\Models\Room;
use App\Hotel\Models\Stay;
use App\Hotel\Services\HotelCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Change de chambre, aujourd'hui ou à une date passée. Le locataire garde son jour de paiement, ses factures
 * et son historique ; le loyer de la nouvelle chambre vaut à partir de la prochaine période.
 */
class ChangeRoom
{
    public function __construct(
        private readonly ChangeRent $changeRent,
        private readonly LogActivity $logActivity,
    ) {}

    /** @return CarbonImmutable Date à partir de laquelle le nouveau loyer s'applique */
    public function handle(Stay $stay, Room $room, int $rentCents, ?CarbonImmutable $on = null): CarbonImmutable
    {
        $on ??= HotelCalendar::today();
        if ($on->gt(HotelCalendar::today())) {
            throw new HotelRuleException('Faites le changement le jour où il a lieu.');
        }

        return DB::transaction(function () use ($stay, $room, $rentCents, $on): CarbonImmutable {
            $stay = Stay::query()->lockForUpdate()->findOrFail($stay->id);
            $room = Room::query()->lockForUpdate()->findOrFail($room->id);
            $actuelle = $stay->currentOccupation ?? throw new HotelRuleException('Ce locataire est parti.');

            if ($actuelle->room_id === $room->id) {
                throw new HotelRuleException('Il est déjà dans cette chambre.');
            }
            if ($on->lt($actuelle->from_date)) {
                throw new HotelRuleException('Cette date est avant son arrivée dans la chambre actuelle.');
            }
            if ($room->currentOccupation()->exists()) {
                throw new HotelRuleException("La chambre {$room->number} est déjà occupée.");
            }
            if ($room->occupations()->real()->whereDate('to_date', '>', $on)->exists()) {
                throw new HotelRuleException("La chambre {$room->number} était encore occupée à cette date.");
            }

            $actuelle->update(['to_date' => $on]);
            $stay->occupations()->create(['room_id' => $room->id, 'from_date' => $on]);
            $this->logActivity->handle('hotel.sejour.chambre', $stay, ['room_id' => $actuelle->room_id], ['room_id' => $room->id, 'from_date' => $on->toDateString()]);

            // Nombre de personnes prévu à la date où le nouveau loyer s'appliquera
            $occupants = $stay->rentOn($this->changeRent->effectiveDate($stay))->occupants ?? 1;

            return $this->changeRent->handle($stay, $rentCents, $occupants);
        });
    }
}
