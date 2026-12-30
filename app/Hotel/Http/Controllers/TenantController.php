<?php

namespace App\Hotel\Http\Controllers;

use App\Hotel\Enums\StayStatus;
use App\Hotel\Models\Stay;
use App\Hotel\Services\ReservationDirectory;
use App\Hotel\Services\TenantDirectory;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class TenantController
{
    public function __construct(
        private readonly TenantDirectory $directory,
        private readonly ReservationDirectory $reservations,
    ) {}

    public function index(): Response
    {
        Gate::authorize('viewAny', Stay::class);

        return Inertia::render('Hotel/Locataires', [
            'presents' => $this->directory->present()->map($this->directory->rowWithFullName(...))->values(),
            'reserves' => $this->reservations->upcoming()->map($this->directory->rowWithFullName(...))->values(),
            'partis' => $this->directory->gone()->map($this->directory->rowWithFullName(...))->values(),
        ]);
    }

    public function show(Stay $stay): Response
    {
        Gate::authorize('view', $stay);

        // Pas encore dans la chambre : sa fiche est celle de la réservation
        if ($stay->status === StayStatus::Planned) {
            return Inertia::render('Hotel/Reservation', ['reservation' => $this->reservations->page($stay)]);
        }

        return Inertia::render('Hotel/Locataire', ['locataire' => $this->directory->sheet($stay)]);
    }
}
