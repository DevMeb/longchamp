<?php

namespace App\Hotel\Http\Controllers;

use App\Hotel\Actions\AddSignedPage;
use App\Hotel\Actions\FinishInspection;
use App\Hotel\Actions\RedoInspection;
use App\Hotel\Actions\StartInspection;
use App\Hotel\Actions\UpdateInspection;
use App\Hotel\Enums\InspectionMode;
use App\Hotel\Enums\ItemState;
use App\Hotel\Http\Requests\InspectionRequest;
use App\Hotel\Models\Inspection;
use App\Hotel\Models\InspectionItem;
use App\Hotel\Models\Stay;
use App\Hotel\Models\StayRoom;
use App\Hotel\Services\ContractDirectory;
use App\Hotel\Services\InspectionDirectory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class InspectionController
{
    public function store(Stay $stay, StartInspection $startInspection): RedirectResponse
    {
        Gate::authorize('update', $stay);

        return redirect()->route('hotel.etat_lieux.show', $startInspection->handle($stay));
    }

    /** « occupation » : chambre quittée après un changement ; sinon celle qu'il quitte. */
    public function storeExit(InspectionRequest $request, Stay $stay, StartInspection $startInspection): RedirectResponse
    {
        $occupation = $request->validated('occupation');

        return redirect()->route('hotel.etat_lieux.show', $startInspection->forExit($stay, $occupation === null ? null : StayRoom::findOrFail((int) $occupation)));
    }

    public function show(Inspection $inspection, InspectionDirectory $directory, ContractDirectory $contracts): Response
    {
        Gate::authorize('view', $inspection);

        return Inertia::render('Hotel/EtatDesLieux', [
            'etat_des_lieux' => fn (): array => $directory->page($inspection),
            // Une seule signature, sur le contrat, qui comprend cet état des lieux
            'avec_contrat' => $contracts->toSign($inspection->occupation->stay) && $contracts->inspection($inspection->occupation->stay)?->is($inspection) === true,
        ]);
    }

    public function update(InspectionRequest $request, Inspection $inspection, UpdateInspection $updateInspection): HttpResponse
    {
        $nombre = fn (string $champ): ?int => $request->validated($champ) === null ? null : (int) $request->validated($champ);
        $updateInspection->handedOver($inspection, $nombre('cles'), $nombre('badges'));

        return response()->noContent();
    }

    public function updateItem(InspectionRequest $request, Inspection $inspection, InspectionItem $item, UpdateInspection $updateInspection): HttpResponse
    {
        $updateInspection->item($item, ItemState::from((string) $request->validated('etat')), $request->validated('remarque'));

        return response()->noContent();
    }

    public function finish(InspectionRequest $request, Inspection $inspection, FinishInspection $finishInspection): RedirectResponse
    {
        $mode = InspectionMode::from((string) $request->validated('mode'));
        $signature = $request->file('signature');
        $finishInspection->handle($inspection, $mode, (string) $request->validated('empreinte'), $signature === null ? null : (string) $signature->get(), $request->validated('motif'));

        return redirect()->route('hotel.etat_lieux.show', $inspection)
            ->with('success', $mode === InspectionMode::Paper ? 'À imprimer, à faire signer, puis à prendre en photo.' : 'État des lieux terminé.');
    }

    public function page(InspectionRequest $request, Inspection $inspection, AddSignedPage $addSignedPage): RedirectResponse
    {
        $addSignedPage->handle($inspection, (string) $request->file('photo')?->get());

        return redirect()->route('hotel.etat_lieux.show', $inspection)->with('success', 'Photo enregistrée.');
    }

    public function redo(Inspection $inspection, RedoInspection $redoInspection): RedirectResponse
    {
        Gate::authorize('update', $inspection);

        return redirect()->route('hotel.etat_lieux.show', $redoInspection->handle($inspection));
    }
}
