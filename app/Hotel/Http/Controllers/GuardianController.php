<?php

namespace App\Hotel\Http\Controllers;

use App\Hotel\Actions\SetGuardian;
use App\Hotel\Http\Requests\GuardianRequest;
use App\Hotel\Models\Contact;
use App\Hotel\Models\Organization;
use App\Hotel\Models\Stay;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class GuardianController
{
    public function edit(Stay $stay): Response
    {
        Gate::authorize('update', $stay);
        $stay->load('person', 'guardian', 'recipients');

        return Inertia::render('Hotel/Tuteur', [
            'sejour' => $stay->id,
            'locataire' => $stay->person->shortName(),
            'tuteur' => [
                'nom' => $stay->guardian->name ?? '',
                'telephone' => $stay->guardian->phone ?? '',
                'adresses' => $stay->recipients->map(fn (Contact $contact): array => ['nom' => $contact->name, 'email' => (string) $contact->email])->all(),
            ],
            // Même tuteur pour plusieurs locataires. Un nom qui ne sert plus, souvent mal écrit, n'est pas proposé
            'connus' => Organization::where('kind', Organization::TUTEUR)->whereHas('guardedStays')->orderBy('name')->with('contacts')->get()
                ->map(fn (Organization $organisme): array => [
                    'nom' => $organisme->name,
                    'telephone' => $organisme->phone ?? '',
                    'adresses' => $organisme->contacts->map(fn (Contact $contact): array => ['nom' => $contact->name, 'email' => (string) $contact->email])->all(),
                ]),
        ]);
    }

    public function update(GuardianRequest $request, Stay $stay, SetGuardian $setGuardian): RedirectResponse
    {
        $nom = trim((string) $request->validated('nom'));
        $setGuardian->handle($stay, $nom === '' ? null : $nom, $request->validated('telephone'), $request->adresses());

        return redirect()->route('hotel.locataires.show', $stay)->with('success', $nom === '' ? 'Tuteur retiré.' : 'Tuteur enregistré.');
    }
}
