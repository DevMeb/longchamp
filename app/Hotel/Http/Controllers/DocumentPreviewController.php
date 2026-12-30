<?php

namespace App\Hotel\Http\Controllers;

use App\Documents\Models\Document;
use App\Hotel\Models\Deposit;
use App\Hotel\Models\Inspection;
use App\Hotel\Models\Invoice;
use App\Hotel\Models\Payment;
use App\Hotel\Models\Stay;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Écran d'un document, avec son bouton « Retour ». Ouvert directement, un PDF n'a aucun bouton dans l'application
 * installée sur un iPhone : le patron devait la fermer. Le fichier vient toujours de DocumentController.
 */
class DocumentPreviewController
{
    public function invoice(Invoice $invoice): Response
    {
        Gate::authorize('view', $invoice);

        return $this->page("Facture {$invoice->number}", route('hotel.factures.pdf', $invoice, false), $invoice->fileTitle(), route('hotel.factures.show', $invoice, false), $invoice->guardianToSend());
    }

    public function receipt(Payment $payment): Response
    {
        Gate::authorize('view', $payment);
        abort_if($payment->receipt_number === null, 404);

        return $this->page("Reçu {$payment->receipt_number}", route('hotel.paiements.recu', $payment, false), "recu-{$payment->receipt_number}", route('hotel.locataires.show', $payment->stay_id, false));
    }

    public function deposit(Deposit $deposit): Response
    {
        Gate::authorize('view', $deposit);
        abort_if($deposit->number === null, 404);
        $annule = $deposit->cancelled_at !== null;

        return $this->page('Dépôt de garantie '.$deposit->number.($annule ? ' (annulé)' : ''), route('hotel.depots.pdf', $deposit, false), $deposit->fileTitle(), route('hotel.locataires.show', $deposit->stay_id, false), $annule ? null : $deposit->stay->guardianToSend());
    }

    public function certificate(Stay $stay, Document $document): Response
    {
        Gate::authorize('view', $stay);
        $attestation = $stay->certificates()->findOrFail($document->id);

        return $this->page('Attestation de résidence', route('hotel.locataires.attestations.pdf', [$stay, $attestation], false), $stay->certificateTitle($attestation), route('hotel.locataires.show', $stay, false), $stay->guardianToSend());
    }

    public function identity(Stay $stay): Response
    {
        Gate::authorize('view', $stay);

        return $this->page('Pièce d’identité', route('hotel.locataires.identite', $stay, false), null, route('hotel.locataires.show', $stay, false));
    }

    public function inspection(Inspection $inspection): Response
    {
        Gate::authorize('view', $inspection);
        abort_if($inspection->print_data === null, 404);

        return $this->page('État des lieux', route('hotel.etat_lieux.pdf', $inspection, false), "etat-des-lieux-{$inspection->id}", route('hotel.etat_lieux.show', $inspection, false));
    }

    public function inspectionPhoto(Inspection $inspection, Document $document): Response
    {
        Gate::authorize('view', $inspection);

        return $this->page('Papier signé', route('hotel.etat_lieux.photos.show', [$inspection, $document], false), null, route('hotel.etat_lieux.show', $inspection, false));
    }

    /**
     * $fichier : nom du PDF envoyé, sans extension. Vide : c'est une photo, qui ne s'envoie pas.
     *
     * @param  array{nom: string, adresses: list<string>, sejour: int}|null  $tuteur
     */
    private function page(string $titre, string $adresse, ?string $fichier, string $retour, ?array $tuteur = null): Response
    {
        return Inertia::render('Hotel/VoirDocument', ['titre' => $titre, 'adresse' => $adresse, 'fichier' => $fichier, 'retour' => $retour, 'tuteur' => $tuteur]);
    }
}
