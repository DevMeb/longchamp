<?php

namespace App\Hotel\Http\Controllers;

use App\Hotel\Actions\CancelCheckIn;
use App\Hotel\Actions\CorrectTenant;
use App\Hotel\Enums\StayStatus;
use App\Hotel\Http\Requests\CorrectTenantRequest;
use App\Hotel\Models\Stay;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** « Je me suis trompé » sur une entrée : corriger la fiche, ou annuler toute l'entrée. */
class CorrectTenantController
{
    public function edit(Stay $stay): Response
    {
        Gate::authorize('update', $stay);
        abort_unless(in_array($stay->status, [StayStatus::Active, StayStatus::Planned], true), 404);
        $caution = $stay->deposit;

        return Inertia::render('Hotel/Corriger', [
            'sejour' => $stay->id,
            'locataire' => $stay->person->shortName(),
            'chambre' => $stay->currentOccupation?->room->number,
            'prenom' => $stay->person->first_name,
            'nom' => $stay->person->last_name,
            'telephone' => $stay->person->phone ?? '',
            'caution_cents' => (int) $caution?->amount_cents,
            'jour' => CorrectTenant::canChangeBillingDay($stay) ? $stay->billing_day : null,
            'annulable' => CancelCheckIn::isPossible($stay),
        ]);
    }

    public function update(CorrectTenantRequest $request, Stay $stay, CorrectTenant $correctTenant): RedirectResponse
    {
        $correctTenant->handle(
            $stay,
            (string) $request->validated('prenom'),
            (string) $request->validated('nom'),
            $request->validated('telephone'),
            filled($request->validated('caution')) ? $request->cents('caution') : null,
            filled($request->validated('jour')) ? (int) $request->validated('jour') : null,
        );

        return redirect()->route('hotel.locataires.show', $stay)->with('success', 'Fiche corrigée.');
    }

    public function cancel(Stay $stay, CancelCheckIn $cancelCheckIn): RedirectResponse
    {
        Gate::authorize('update', $stay);
        $cancelCheckIn->handle($stay);

        return redirect()->route('hotel.accueil')->with('success', 'Entrée annulée : la chambre est libre.');
    }
}
