<?php

namespace App\Hotel\Http\Controllers;

use App\Hotel\Actions\CheckInFromForm;
use App\Hotel\Enums\StayStatus;
use App\Hotel\Http\Requests\CheckInRequest;
use App\Hotel\Models\Stay;
use App\Hotel\Services\CheckInPreview;
use App\Hotel\Services\HotelCalendar;
use App\Hotel\Services\InspectionDirectory;
use App\Hotel\Services\RoomDirectory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class CheckInController
{
    public function create(Request $request, RoomDirectory $rooms, CheckInPreview $preview): Response
    {
        Gate::authorize('create', Stay::class);

        return Inertia::render('Hotel/Entrer', [
            'reservation' => $request->routeIs('hotel.reserver.create'),
            'chambres' => $rooms->free(...),
            'anciens' => $preview->formerTenants(...),
            'choisie' => $request->string('chambre')->toString() ?: null,
            'cle' => (string) Str::uuid(),
            'aujourdhui' => HotelCalendar::today()->toDateString(),
            // Dates de paiement et périodes, recalculées par le serveur à chaque changement de date
            'apercu' => fn (): ?array => $preview->periods($request->string('date')->toString(), $request->integer('jour') ?: null),
        ]);
    }

    public function store(CheckInRequest $request, CheckInFromForm $checkIn): RedirectResponse
    {
        $stay = $checkIn->handle($request);

        return $request->isReservation()
            ? redirect()->route('hotel.locataires.show', $stay)->with('success', 'Chambre réservée. Envoyez les deux documents.')
            : redirect()->route('hotel.entrer.termine', $stay);
    }

    public function done(Stay $stay, InspectionDirectory $inspections): Response
    {
        Gate::authorize('view', $stay);
        abort_if(in_array($stay->status, [StayStatus::Cancelled, StayStatus::Planned], true), 404);
        $stay->load('person', 'currentOccupation.room', 'payments', 'deposit', 'invoices');
        $recus = $stay->payments->whereNull('cancelled_at');
        $paiement = $recus->first();

        return Inertia::render('Hotel/EntrerTermine', [
            'sejour' => $stay->id,
            'etat_des_lieux' => $inspections->forStay($stay),
            'prenom' => $stay->person->first_name,
            'chambre' => $stay->currentOccupation?->room->number,
            'encaisse_cents' => $paiement === null ? null : (int) $recus->sum('amount_cents') + (int) $stay->deposit?->amount_cents,
            'depot' => $stay->deposit?->number === null ? null : $stay->deposit->id,
            'facture' => $paiement === null ? null : $stay->invoices->whereNull('cancelled_at')->first()?->id,
            'recu' => $paiement?->receipt_number === null ? null : ['id' => $paiement->id, 'numero' => $paiement->receipt_number],
        ]);
    }
}
