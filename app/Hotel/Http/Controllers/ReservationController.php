<?php

namespace App\Hotel\Http\Controllers;

use App\Hotel\Actions\CancelReservation;
use App\Hotel\Actions\EnterReservedStay;
use App\Hotel\Actions\ReceiveDeposit;
use App\Hotel\Enums\PaymentMethod;
use App\Hotel\Http\Requests\ReservationRequest;
use App\Hotel\Models\Stay;
use Illuminate\Http\RedirectResponse;

/** Suite d'une réservation. Son écran remplace la fiche tant que la personne n'est pas entrée (TenantController::show). */
class ReservationController
{
    public function receiveDeposit(ReservationRequest $request, Stay $stay, ReceiveDeposit $receiveDeposit): RedirectResponse
    {
        $receiveDeposit->handle($stay);

        return $this->back($stay, 'Caution reçue : la demande est soldée.');
    }

    public function undoDeposit(ReservationRequest $request, Stay $stay, ReceiveDeposit $receiveDeposit): RedirectResponse
    {
        $receiveDeposit->undo($stay);

        return $this->back($stay, 'La caution est de nouveau à payer.');
    }

    public function enter(ReservationRequest $request, Stay $stay, EnterReservedStay $enterReservedStay): RedirectResponse
    {
        $photo = $request->file('identite');
        $enterReservedStay->handle($stay, $photo === null ? null : (string) $photo->get());

        return redirect()->route('hotel.entrer.termine', $stay);
    }

    public function cancel(ReservationRequest $request, Stay $stay, CancelReservation $cancelReservation): RedirectResponse
    {
        $cancelReservation->handle($stay, PaymentMethod::tryFrom((string) $request->validated('comment')) ?? PaymentMethod::Cash);

        return redirect()->route('hotel.accueil')->with('success', 'Réservation annulée : la chambre est libre.');
    }

    private function back(Stay $stay, string $message): RedirectResponse
    {
        return redirect()->route('hotel.locataires.show', $stay)->with('success', $message);
    }
}
