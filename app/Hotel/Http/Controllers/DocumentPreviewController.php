<?php

namespace App\Hotel\Http\Controllers;

use App\Documents\FileTitle;
use App\Documents\Models\Document;
use App\Hotel\Enums\InspectionDirection;
use App\Hotel\Enums\StayStatus;
use App\Hotel\Models\Contract;
use App\Hotel\Models\Deposit;
use App\Hotel\Models\Inspection;
use App\Hotel\Models\Invoice;
use App\Hotel\Models\Payment;
use App\Hotel\Models\Stay;
use App\Hotel\Services\ContractText;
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

    public function contract(Contract $contract): Response
    {
        Gate::authorize('view', $contract);

        return $this->page("Contrat {$contract->number}", route('hotel.contrats.pdf', $contract, false), $contract->fileTitle(), route('hotel.locataires.show', $contract->stay_id, false), $contract->cancelled_at === null ? $contract->stay->guardianToSend() : null);
    }

    public function contractPage(Contract $contract, Document $document): Response
    {
        Gate::authorize('view', $contract);

        return $this->page('Contrat signé', route('hotel.contrats.photo', [$contract, $document], false), null, route('hotel.locataires.contrat', $contract->stay_id, false));
    }

    public function contractDraft(Stay $stay): Response
    {
        Gate::authorize('view', $stay);
        abort_unless(in_array($stay->status, [StayStatus::Active, StayStatus::Planned], true), 404);

        return $this->page(ContractText::isValidated() ? 'Contrat à lire' : 'Projet de contrat', route('hotel.locataires.contrat.projet', $stay, false), FileTitle::from('contrat à lire '.$stay->person->last_name), route('hotel.locataires.show', $stay, false), $stay->guardianToSend());
    }

    public function rules(): Response
    {
        Gate::authorize('viewAny', Stay::class);
        abort_unless(ContractText::isValidated(), 404);

        return $this->page('Règlement intérieur', route('hotel.reglement.pdf', [], false), 'REGLEMENT INTERIEUR', route('hotel.chambres.index', [], false));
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

        return $this->page($inspection->direction === InspectionDirection::Exit ? 'État des lieux de sortie' : 'État des lieux', route('hotel.etat_lieux.pdf', $inspection, false), "etat-des-lieux-{$inspection->id}", route('hotel.etat_lieux.show', $inspection, false));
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
