<?php

namespace App\Hotel\Http\Controllers;

use App\Hotel\Models\Room;
use App\Hotel\Services\ContractText;
use App\Hotel\Services\RoomDirectory;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class RoomController
{
    public function __construct(private readonly RoomDirectory $directory) {}

    public function index(): Response
    {
        Gate::authorize('viewAny', Room::class);

        return Inertia::render('Hotel/Chambres', ['zones' => $this->directory->byZone(), 'reglement' => ContractText::isValidated()]);
    }

    public function show(Room $room): Response
    {
        Gate::authorize('view', $room);

        return Inertia::render('Hotel/Chambre', [
            'chambre' => $this->directory->describe($room),
            'historique' => $this->directory->history($room),
        ]);
    }
}
