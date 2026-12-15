<?php

namespace App\Hotel\Http\Controllers;

use App\Hotel\Actions\UpdateRoomPrices;
use App\Hotel\Http\Requests\UpdateRoomPricesRequest;
use App\Hotel\Models\Room;
use App\Hotel\Services\RoomDirectory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class RoomPriceController
{
    public function edit(Room $room, RoomDirectory $directory): Response
    {
        Gate::authorize('updatePrices', $room);

        return Inertia::render('Hotel/ChambrePrix', ['chambre' => $directory->describe($room)]);
    }

    public function update(UpdateRoomPricesRequest $request, Room $room, UpdateRoomPrices $updateRoomPrices): RedirectResponse
    {
        $updateRoomPrices->handle($room, $request->singleCents(), $request->doubleCents());

        return redirect()->route('hotel.chambres.show', $room)
            ->with('success', "Prix proposé de la chambre {$room->number} enregistré.");
    }
}
