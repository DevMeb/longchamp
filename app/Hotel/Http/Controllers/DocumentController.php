<?php

namespace App\Hotel\Http\Controllers;

use App\Activity\Actions\LogActivity;
use App\Documents\Models\Document;
use App\Hotel\Enums\StayStatus;
use App\Hotel\Models\Contract;
use App\Hotel\Models\Deposit;
use App\Hotel\Models\Inspection;
use App\Hotel\Models\Invoice;
use App\Hotel\Models\Payment;
use App\Hotel\Models\Stay;
use App\Hotel\Services\ContractText;
use App\Hotel\Services\HotelDocuments;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** Documents privés : servis seulement ici, après contrôle des droits, jamais gardés en cache. */
class DocumentController
{
    public function __construct(private readonly HotelDocuments $documents) {}

    public function invoice(Invoice $invoice): Response
    {
        Gate::authorize('view', $invoice);

        return $this->send($this->documents->invoice($invoice), "{$invoice->fileTitle()}.pdf");
    }

    public function receipt(Payment $payment): Response
    {
        Gate::authorize('view', $payment);
        abort_if($payment->receipt_number === null, 404);

        return $this->send($this->documents->receipt($payment), "recu-{$payment->receipt_number}.pdf");
    }

    public function deposit(Deposit $deposit): Response
    {
        Gate::authorize('view', $deposit);
        abort_if($deposit->number === null, 404);

        return $this->send($this->documents->deposit($deposit), "{$deposit->fileTitle()}.pdf");
    }

    public function contract(Contract $contract): Response
    {
        Gate::authorize('view', $contract);

        return $this->send($this->documents->contract($contract), "{$contract->fileTitle()}.pdf");
    }

    /** Page du contrat signé sur papier. */
    public function contractPage(Contract $contract, Document $document): Response
    {
        Gate::authorize('view', $contract);

        return $this->send($contract->pages()->findOrFail($document->id), 'photo.jpg', 'image/jpeg');
    }

    /** À lire avant de signer : fait à la demande, jamais archivé. */
    public function contractDraft(Stay $stay): Response
    {
        Gate::authorize('view', $stay);
        abort_unless(in_array($stay->status, [StayStatus::Active, StayStatus::Planned], true), 404);

        return $this->respond($this->documents->contractDraft($stay), 'contrat-a-lire.pdf');
    }

    public function rules(ContractText $text): Response
    {
        Gate::authorize('viewAny', Stay::class);
        abort_unless(ContractText::isValidated(), 404);

        return $this->respond($this->documents->rulesPoster($text), 'reglement-interieur.pdf');
    }

    public function certificate(Stay $stay, Document $document): Response
    {
        Gate::authorize('view', $stay);
        $attestation = $stay->certificates()->findOrFail($document->id);

        return $this->send($attestation, $stay->certificateTitle($attestation).'.pdf');
    }

    /** Donnée sensible : chaque ouverture est notée dans le journal. */
    public function identity(Stay $stay, LogActivity $logActivity): Response
    {
        Gate::authorize('view', $stay);
        $photo = Document::where(['type' => 'identite', 'documentable_type' => $stay->person->getMorphClass(), 'documentable_id' => $stay->person_id])
            ->orderByDesc('id')->firstOrFail();
        $logActivity->handle('hotel.identite.ouverte', $stay->person);

        return $this->send($photo, 'piece-identite.jpg', 'image/jpeg');
    }

    public function inspection(Inspection $inspection): Response
    {
        Gate::authorize('view', $inspection);
        abort_if($inspection->print_data === null, 404);

        return $this->send($this->documents->inspection($inspection), "etat-des-lieux-{$inspection->id}.pdf");
    }

    /** Photo d'un élément, ou page du papier signé. */
    public function inspectionPhoto(Inspection $inspection, Document $document): Response
    {
        Gate::authorize('view', $inspection);

        return $this->send($inspection->photos()->find($document->id) ?? $inspection->pages()->findOrFail($document->id), 'photo.jpg', 'image/jpeg');
    }

    private function send(Document $document, string $nom, string $type = 'application/pdf'): Response
    {
        return $this->respond($document->contents(), $nom, $type);
    }

    private function respond(string $contenu, string $nom, string $type = 'application/pdf'): Response
    {
        return response($contenu, 200, [
            'Content-Type' => $type,
            'Content-Disposition' => "inline; filename=\"{$nom}\"",
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
