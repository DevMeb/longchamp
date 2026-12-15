<?php

namespace App\Hotel\Actions;

use App\Activity\Actions\LogActivity;
use App\Hotel\Enums\ZoneCode;
use App\Hotel\Models\Room;
use App\Hotel\Models\Zone;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Enregistre les chambres lues par RoomFile : tout ou rien. Une chambre déjà saisie est corrigée tant
 * qu'elle n'a jamais été louée. Les chambres absentes du fichier ne sont retirées que sur demande, et
 * seulement si elles n'ont jamais été louées.
 *
 * @phpstan-import-type LigneChambre from RoomFile
 *
 * @phpstan-type Plan array{refusees: list<string>, absentes: list<string>, absentes_louees: list<string>, changements: array<string, string>}
 */
class ImportRooms
{
    private const array CHAMPS = ['zone_id', 'private_wc', 'shared_kitchen_wc', 'price_single_cents', 'price_double_cents'];

    public function __construct(private readonly LogActivity $logActivity) {}

    /**
     * Ce que ferait l'enregistrement, sans rien écrire.
     *
     * @param  list<LigneChambre>  $lignes
     * @return Plan
     */
    public function plan(array $lignes): array
    {
        $existantes = Room::query()->with('zone')->withExists('occupations')->get()->keyBy('number');
        $numeros = array_column($lignes, 'number');
        $plan = ['refusees' => [], 'absentes' => [], 'absentes_louees' => [], 'changements' => []];

        foreach ($lignes as $ligne) {
            $room = $existantes->get($ligne['number']);
            if ($room === null) {
                $plan['changements'][$ligne['number']] = 'nouvelle';
            } elseif ($room->getAttribute('occupations_exists')) {
                $plan['refusees'][] = $room->number;
            } else {
                $identique = $room->zone->code === $ligne['zone']->value
                    && $room->private_wc === $ligne['private_wc']
                    && $room->shared_kitchen_wc === $ligne['shared_kitchen_wc']
                    && $room->price_single_cents === $ligne['price_single_cents']
                    && $room->price_double_cents === $ligne['price_double_cents'];
                $plan['changements'][$room->number] = $identique ? 'inchangée' : 'remplace l’ancienne saisie';
            }
        }

        foreach ($existantes as $room) {
            if (! in_array($room->number, $numeros, true)) {
                $plan[$room->getAttribute('occupations_exists') ? 'absentes_louees' : 'absentes'][] = $room->number;
            }
        }

        return $plan;
    }

    /** @param  list<LigneChambre>  $lignes */
    public function handle(array $lignes, bool $retirerAbsentes = false): void
    {
        DB::transaction(function () use ($lignes, $retirerAbsentes): void {
            // Verrou puis nouveau contrôle : un locataire a pu entrer depuis l'affichage du plan
            Room::query()->lockForUpdate()->get();
            $plan = $this->plan($lignes);
            if ($plan['refusees'] !== []) {
                throw new RuntimeException('Chambres louées entre-temps : '.implode(', ', $plan['refusees']).'. Rien n’a été enregistré.');
            }

            $zones = [];
            foreach (ZoneCode::cases() as $zone) {
                $zones[$zone->value] = Zone::updateOrCreate(
                    ['code' => $zone->value],
                    ['name' => $zone->label(), 'position' => $zone->position()],
                )->id;
            }

            foreach ($lignes as $ligne) {
                $room = Room::firstOrNew(['number' => $ligne['number']]);
                $avant = $room->exists ? $room->only(self::CHAMPS) : null;
                $room->fill([
                    'zone_id' => $zones[$ligne['zone']->value],
                    'private_wc' => $ligne['private_wc'],
                    'shared_kitchen_wc' => $ligne['shared_kitchen_wc'],
                    'price_single_cents' => $ligne['price_single_cents'],
                    'price_double_cents' => $ligne['price_double_cents'],
                ]);
                if ($room->isDirty()) {
                    $room->save();
                    $this->logActivity->handle('hotel.chambre.saisie', $room, $avant, $room->only(self::CHAMPS));
                }
            }

            if ($retirerAbsentes) {
                foreach (Room::whereIn('number', $plan['absentes'])->get() as $room) {
                    $this->logActivity->handle('hotel.chambre.retrait', $room, $room->only(['number', ...self::CHAMPS]));
                    $room->delete();
                }
            }
        });
    }
}
