<?php

namespace App\Hotel\Http\Controllers;

use App\Hotel\Actions\AddContractPage;
use App\Hotel\Actions\RedoContract;
use App\Hotel\Actions\SignContract;
use App\Hotel\Enums\InspectionMode;
use App\Hotel\Enums\StayStatus;
use App\Hotel\Http\Requests\ContractRequest;
use App\Hotel\Models\Contract;
use App\Hotel\Models\Stay;
use App\Hotel\Services\ContractDirectory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** Contrat, règlement et état des lieux : lire, signer une fois, ou imprimer. */
class ContractController
{
    public function show(Stay $stay, ContractDirectory $contracts): Response
    {
        Gate::authorize('update', $stay);
        abort_unless($stay->status === StayStatus::Active, 404);

        return Inertia::render('Hotel/Contrat', ['contrat' => fn (): array => $contracts->page(Stay::findOrFail($stay->id))]);
    }

    public function store(ContractRequest $request, Stay $stay, SignContract $signContract): RedirectResponse
    {
        $mode = InspectionMode::from((string) $request->validated('mode'));
        $signature = $request->file('signature');
        $signContract->handle($stay, $mode, (string) $request->validated('empreinte'), $signature === null ? null : (string) $signature->get(), $request->validated('tuteur'));

        return $this->back($stay->id, $mode === InspectionMode::Paper ? 'À imprimer, à faire signer, puis à prendre en photo.' : 'Contrat signé.');
    }

    public function page(ContractRequest $request, Contract $contract, AddContractPage $addContractPage): RedirectResponse
    {
        $addContractPage->handle($contract, (string) $request->file('photo')?->get());

        return $this->back($contract->stay_id, 'Photo enregistrée.');
    }

    public function redo(Contract $contract, RedoContract $redoContract): RedirectResponse
    {
        Gate::authorize('update', $contract);
        $redoContract->handle($contract);

        return $this->back($contract->stay_id, 'Ancien contrat remplacé : faites signer le nouveau.');
    }

    private function back(int $stay, string $message): RedirectResponse
    {
        return redirect()->route('hotel.locataires.contrat', $stay)->with('success', $message);
    }
}
