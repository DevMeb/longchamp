<?php

namespace App\Hotel\Http\Controllers;

use App\Hotel\Actions\CancelInvoice;
use App\Hotel\Actions\CorrectInvoice;
use App\Hotel\Actions\RedoInvoice;
use App\Hotel\Http\Requests\InvoiceRequest;
use App\Hotel\Models\Invoice;
use App\Hotel\Services\InvoiceDirectory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class InvoiceController
{
    public function index(Request $request, InvoiceDirectory $directory): Response
    {
        Gate::authorize('viewAny', Invoice::class);

        return Inertia::render('Hotel/Factures', $directory->month($request->string('mois')->toString()));
    }

    public function show(Invoice $invoice, InvoiceDirectory $directory): Response
    {
        Gate::authorize('view', $invoice);

        return Inertia::render('Hotel/Facture', ['facture' => $directory->describe($invoice)]);
    }

    public function update(InvoiceRequest $request, Invoice $invoice, CorrectInvoice $correctInvoice): RedirectResponse
    {
        $correctInvoice->handle($invoice, $request->cents('montant'));

        return redirect()->route('hotel.factures.show', $invoice)->with('success', 'Montant corrigé.');
    }

    public function cancel(InvoiceRequest $request, Invoice $invoice, CancelInvoice $cancelInvoice): RedirectResponse
    {
        $cancelInvoice->handle($invoice, (string) $request->validated('motif'));

        return redirect()->route('hotel.factures.show', $invoice)->with('success', "Facture {$invoice->number} annulée.");
    }

    public function redo(Invoice $invoice, RedoInvoice $redoInvoice): RedirectResponse
    {
        Gate::authorize('update', $invoice);
        $nouvelle = $redoInvoice->handle($invoice);

        return redirect()->route('hotel.factures.show', $nouvelle)->with('success', "Facture refaite : {$nouvelle->number}.");
    }
}
