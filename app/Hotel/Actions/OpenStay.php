<?php

namespace App\Hotel\Actions;

use App\Hotel\Enums\CafStatus;
use App\Hotel\Enums\StayKind;
use App\Hotel\Enums\StayStatus;
use App\Hotel\HotelRuleException;
use App\Hotel\Models\Person;
use App\Hotel\Models\Room;
use App\Hotel\Models\Stay;
use Carbon\CarbonImmutable;

/**
 * Installe une personne dans une chambre libre : séjour au mois, occupation, loyer, situation CAF. Commun à
 * l'arrivée (CheckIn) et à la reprise (ResumeStay), qui l'appellent dans leur transaction.
 */
class OpenStay
{
    public function handle(
        Room $room,
        Person $person,
        int $occupants,
        int $rentCents,
        CarbonImmutable $startDate,
        int $billingDay,
        CarbonImmutable $billingStartsOn,
        CafStatus $caf,
        int $openingBalanceCents = 0,
    ): Stay {
        $room = Room::query()->lockForUpdate()->findOrFail($room->id);
        Person::query()->lockForUpdate()->findOrFail($person->id);

        if ($room->currentOccupation()->exists()) {
            throw new HotelRuleException("La chambre {$room->number} est déjà occupée.");
        }
        if ($person->stays()->where('status', StayStatus::Active)->exists()) {
            throw new HotelRuleException("{$person->shortName()} a déjà une chambre.");
        }
        if ($occupants < 1 || $occupants > $room->max_occupants) {
            throw new HotelRuleException("Pas plus de {$room->max_occupants} personnes dans une chambre.");
        }
        if ($rentCents <= 0) {
            throw new HotelRuleException('Le loyer doit être plus grand que zéro.');
        }
        // Les dates de deux locataires ne se chevauchent pas : la chambre est libre le jour du départ
        if ($room->occupations()->real()->whereDate('to_date', '>', $startDate)->exists()) {
            throw new HotelRuleException("La chambre {$room->number} était encore occupée à cette date.");
        }

        $stay = Stay::create([
            'person_id' => $person->id,
            'kind' => StayKind::Monthly,
            'status' => StayStatus::Active,
            'start_date' => $startDate,
            'billing_day' => $billingDay,
            'billing_starts_on' => $billingStartsOn,
            'opening_balance_cents' => $openingBalanceCents,
        ]);
        $stay->occupations()->create(['room_id' => $room->id, 'from_date' => $startDate]);
        $stay->rents()->create(['amount_cents' => $rentCents, 'unit' => 'month', 'occupants' => $occupants, 'effective_from' => $startDate]);
        $stay->cafStatuses()->create(['status' => $caf, 'effective_from' => $startDate]);

        return $stay;
    }
}
