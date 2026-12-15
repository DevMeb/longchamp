<?php

namespace App\Hotel\Services;

use App\Hotel\Models\Room;
use App\Hotel\Models\StayRoom;
use App\Hotel\Models\Zone;
use Illuminate\Support\Collection;

/**
 * Données des écrans Accueil et Chambres. Seuls le prénom et l'initiale du nom sont envoyés.
 *
 * @phpstan-type Occupant array{nom: string, loyer_cents: int|null, depuis: string}
 * @phpstan-type Chambre array{numero: string, zone: string, equipement: string, partagee: bool, wc: bool, prix_seul_cents: int, prix_deux_cents: int|null, occupant: Occupant|null}
 */
class RoomDirectory
{
    /** @return list<array{code: string, nom: string, chambres: list<Chambre>}> */
    public function byZone(): array
    {
        return array_values(Zone::query()
            ->whereHas('rooms')
            ->with('rooms.currentOccupation.stay.person', 'rooms.currentOccupation.stay.rents')
            ->orderBy('position')
            ->get()
            ->map(fn (Zone $zone): array => [
                'code' => $zone->code,
                'nom' => $zone->name,
                'chambres' => $this->sorted($zone->rooms->each->setRelation('zone', $zone)),
            ])
            ->all());
    }

    /** @return Chambre */
    public function describe(Room $room): array
    {
        $occupation = $room->currentOccupation;

        return [
            'numero' => $room->number,
            'zone' => $room->zone->name,
            'equipement' => $room->equipment(),
            'partagee' => $room->shared_kitchen_wc,
            'wc' => $room->private_wc,
            'prix_seul_cents' => $room->price_single_cents,
            'prix_deux_cents' => $room->price_double_cents,
            'occupant' => $occupation ? [
                'nom' => $occupation->stay->person->shortName(),
                'loyer_cents' => $occupation->stay->rentOn(HotelCalendar::today())?->amount_cents,
                'depuis' => $occupation->from_date->locale('fr')->isoFormat('D MMM YYYY'),
            ] : null,
        ];
    }

    /**
     * « Qui l'a louée » : occupations terminées, la plus récente d'abord, au loyer de l'époque.
     *
     * @return list<array{nom: string, periode: string, loyer_cents: int|null}>
     */
    public function history(Room $room): array
    {
        return array_values($room->occupations()
            ->whereNotNull('to_date')
            ->with('stay.person', 'stay.rents')
            ->orderByDesc('to_date')
            ->get()
            ->map(fn (StayRoom $occupation): array => [
                'nom' => $occupation->stay->person->shortName(),
                'periode' => $occupation->from_date->locale('fr')->isoFormat('MMM YYYY').' → '.$occupation->to_date?->locale('fr')->isoFormat('MMM YYYY'),
                // Veille du départ : le jour même, un nouveau loyer vaut déjà pour la chambre suivante
                'loyer_cents' => $occupation->stay->rentOn(($occupation->to_date ?? $occupation->from_date)->subDay()->max($occupation->from_date))?->amount_cents,
            ])
            ->all());
    }

    /**
     * Ordre naturel des numéros : 2 avant 10, et « 12 bis » après 12.
     *
     * @param  Collection<int, Room>  $rooms
     * @return list<Chambre>
     */
    private function sorted(Collection $rooms): array
    {
        return array_values($rooms
            ->sortBy('number', SORT_NATURAL)
            ->map(fn (Room $room): array => $this->describe($room))
            ->all());
    }
}
