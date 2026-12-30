<?php

namespace App\Hotel\Http\Controllers;

use App\Hotel\Actions\IssueExtraInvoice;
use App\Hotel\Enums\StayStatus;
use App\Hotel\Http\Requests\ExtraInvoiceRequest;
use App\Hotel\Models\InspectionItem;
use App\Hotel\Models\Stay;
use App\Hotel\Services\ExtraCharges;
use App\Hotel\Services\HotelCalendar;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** Facture divers : ce que le locataire a perdu ou abîmé, même après son départ. */
class ExtraInvoiceController
{
    public function create(Stay $stay, ExtraCharges $charges): Response
    {
        Gate::authorize('update', $stay);
        abort_unless(in_array($stay->status, [StayStatus::Active, StayStatus::Ended], true), 404);

        return Inertia::render('Hotel/FactureDivers', [
            'sejour' => $stay->id,
            'nom' => $stay->person->shortName(),
            'options' => $charges->options($stay),
            'photos_sortie' => (int) $charges->exit($stay)?->items->filter(fn (InspectionItem $item): bool => $item->photos->isNotEmpty())->count(),
            'photos_max' => IssueExtraInvoice::PHOTOS,
            'cle' => (string) Str::uuid(),
            'aujourdhui' => HotelCalendar::today()->toDateString(),
        ]);
    }

    public function store(ExtraInvoiceRequest $request, Stay $stay, IssueExtraInvoice $issue): RedirectResponse
    {
        $invoice = $issue->handle($stay, $request->lines(), (string) $request->validated('cle'), $request->validated('remarque'), $request->day('date'), $request->photoContents(), $request->boolean('photos_sortie'));

        return redirect()->route('hotel.factures.show', $invoice)->with('success', "Facture {$invoice->number} faite. Envoyez-la, ou encaissez.");
    }
}
