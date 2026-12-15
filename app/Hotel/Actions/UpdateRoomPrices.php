<?php

namespace App\Hotel\Actions;

use App\Activity\Actions\LogActivity;
use App\Hotel\Models\Room;
use Illuminate\Support\Facades\DB;

/** Change le prix proposé aux prochains locataires. Le loyer de l'occupant actuel ne bouge pas. */
class UpdateRoomPrices
{
    public function __construct(private readonly LogActivity $logActivity) {}

    public function handle(Room $room, int $singleCents, ?int $doubleCents): void
    {
        DB::transaction(function () use ($room, $singleCents, $doubleCents): void {
            $champs = ['price_single_cents', 'price_double_cents'];
            // Relue sous verrou : deux envois simultanés noteraient sinon un « avant » faux
            $room = Room::query()->lockForUpdate()->findOrFail($room->id);
            $avant = $room->only($champs);

            $room->update(['price_single_cents' => $singleCents, 'price_double_cents' => $doubleCents]);

            if ($room->wasChanged($champs)) {
                $this->logActivity->handle('hotel.chambre.prix', $room, $avant, $room->only($champs));
            }
        });
    }
}
