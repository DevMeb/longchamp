<?php

namespace App\Hotel\Http\Controllers;

use App\Hotel\Actions\IssueResidenceCertificate;
use App\Hotel\Http\Requests\ResidenceCertificateRequest;
use App\Hotel\Models\Stay;
use App\Hotel\Services\ResidenceCertificate;
use App\Settings\Models\Establishment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** « Faire une attestation de résidence » : ce qui sera écrit, puis le PDF. */
class ResidenceCertificateController
{
    public function create(Stay $stay, ResidenceCertificate $certificate): Response
    {
        Gate::authorize('update', $stay);

        return Inertia::render('Hotel/Attestation', [
            'sejour' => $stay->id,
            'nom' => $stay->person->shortName(),
            'contenu' => $certificate->content($stay),
            'signataire' => Establishment::current()->hasSignatory(),
        ]);
    }

    public function store(ResidenceCertificateRequest $request, Stay $stay, IssueResidenceCertificate $issue): RedirectResponse
    {
        $document = $issue->handle($stay, $request->boolean('loyer'));

        return redirect()->route('hotel.locataires.attestations.voir', [$stay, $document]);
    }
}
