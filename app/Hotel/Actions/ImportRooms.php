<?php

namespace App\Hotel\Actions;

use App\Activity\Actions\LogActivity;
use App\Hotel\Enums\ZoneCode;
use App\Hotel\Models\Room;
use App\Hotel\Models\Zone;
use Illuminate\Support\Facades\DB;

/**
 * Enregistre les chambres lues par RoomFile : tout ou rien. Une chambre déjà saisie est corrigée tant
 * qu'elle n'a jamais été louée (voir alreadyRented) ; aucune chambre n'est supprimée.
 *
 * @phpstan-import-type LigneChambre from RoomFile
 */
class ImportRooms
{
    public function __construct(private readonly LogActivity $logActivity) {}

    /**
     * Numéros du fichier qui ont déjà eu un locataire : leurs caractéristiques ne changent plus.
     *
     * @param  list<LigneChambre>  $lignes
     * @return list<string>
     */
    public function alreadyRented(array $lignes): array
    {
        return array_values(Room::query()
            ->whereIn('number', array_column($lignes, 'number'))
            ->whereHas('occupations')
            ->pluck('number')
            ->all());
    }

    /** @param  list<LigneChambre>  $lignes */
    public function handle(array $lignes): void
    {
        DB::transaction(function () use ($lignes): void {
            $zones = [];
            foreach (ZoneCode::cases() as $zone) {
                $zones[$zone->value] = Zone::updateOrCreate(
                    ['code' => $zone->value],
                    ['name' => $zone->label(), 'position' => $zone->position()],
                )->id;
            }

            foreach ($lignes as $ligne) {
                $room = Room::updateOrCreate(['number' => $ligne['number']], [
                    'zone_id' => $zones[$ligne['zone']->value],
                    'private_wc' => $ligne['private_wc'],
                    'shared_kitchen_wc' => $ligne['shared_kitchen_wc'],
                    'price_single_cents' => $ligne['price_single_cents'],
                    'price_double_cents' => $ligne['price_double_cents'],
                ]);
                $this->logActivity->handle('hotel.chambre.saisie', $room, after: $room->only([
                    'number', 'zone_id', 'private_wc', 'shared_kitchen_wc', 'price_single_cents', 'price_double_cents',
                ]));
            }
        });
    }
}
