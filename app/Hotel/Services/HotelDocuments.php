<?php

namespace App\Hotel\Services;

use App\Documents\Actions\ArchivePdf;
use App\Documents\Models\Document;
use App\Hotel\Enums\PayerKind;
use App\Hotel\Enums\PaymentMethod;
use App\Hotel\Models\Deposit;
use App\Hotel\Models\Invoice;
use App\Hotel\Models\InvoiceLine;
use App\Hotel\Models\Payment;
use App\Hotel\Models\PaymentAllocation;
use App\Hotel\Models\StayRoom;
use App\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use LogicException;
use NumberFormatter;

/**
 * PDF de l'hôtel. Le contenu imprimé est figé à l'émission (print_data, dans la transaction) : un worker en
 * retard, un paiement ou une annulation arrivés entre-temps n'y changent rien. Le premier appel fabrique et
 * archive le PDF ; les suivants rendent le document archivé.
 */
class HotelDocuments
{
    public function __construct(private readonly ArchivePdf $archivePdf) {}

    public function invoice(Invoice $invoice): Document
    {
        return Cache::lock("pdf.facture-{$invoice->id}", 60)->block(20, function () use ($invoice): Document {
            $donnees = $invoice->refresh()->print_data ?? throw new LogicException("Facture {$invoice->id} sans contenu à imprimer.");

            return $invoice->documents()->where('version', $donnees['version'])->first()
                ?? $this->archivePdf->handle($invoice, 'facture', $invoice->number, (int) $donnees['version'], 'pdf.facture', $donnees);
        });
    }

    public function receipt(Payment $payment): Document
    {
        return Cache::lock("pdf.recu-{$payment->id}", 60)->block(20, function () use ($payment): Document {
            $payment->refresh();
            $numero = $payment->receipt_number ?? throw new LogicException('Seul un paiement en espèces a un reçu.');

            $donnees = $payment->print_data ?? [];
            $version = (int) ($donnees['version'] ?? 1);

            return $payment->documents()->where('version', $version)->first()
                ?? $this->archivePdf->handle($payment, 'recu', $numero, $version, 'pdf.recu', $donnees);
        });
    }

    /** @return array<string, mixed> Contenu de la facture au moment où elle est émise ou corrigée */
    public function invoiceData(Invoice $invoice, int $version): array
    {
        $invoice = Invoice::with([...Invoice::POUR_CALCULS, 'stay.person'])->findOrFail($invoice->id);
        $parCaf = $invoice->paid(PayerKind::Caf);

        return [
            'version' => $version,
            'numero' => $invoice->number,
            'date' => $this->longDate($invoice->issue_date),
            'echeance' => $this->longDate($invoice->due_date),
            'locataire' => $invoice->stay->person->fullName(),
            'chambre' => $this->roomOn($invoice),
            'copie_a' => $invoice->stay->guardian?->name,
            'lignes' => $invoice->lines->map(fn (InvoiceLine $ligne): array => ['libelle' => $ligne->label, 'montant' => Money::formatFull($ligne->amount_cents)])->all(),
            'derniere_apl' => $this->lastPayment($invoice, fn (Payment $p): bool => $p->payer_kind === PayerKind::Caf),
            'dernieres_especes' => $this->lastPayment($invoice, fn (Payment $p): bool => $p->method === PaymentMethod::Cash && $p->payer_kind === PayerKind::Tenant),
            'total' => Money::formatFull($invoice->total()),
            'par_caf' => Money::formatFull($parCaf),
            'par_locataire' => Money::formatFull($invoice->paid() - $parCaf),
            'reste' => Money::formatFull($invoice->remaining()),
        ];
    }

    /**
     * Dernier versement reçu sur le séjour, montant et date, comme sur les factures du patron.
     *
     * @param  callable(Payment): bool  $lequel
     * @return array{montant: string, date: string}|null
     */
    private function lastPayment(Invoice $invoice, callable $lequel): ?array
    {
        $versement = $invoice->stay->payments->whereNull('cancelled_at')->last($lequel);

        return $versement === null ? null : ['montant' => Money::formatFull($versement->amount_cents), 'date' => $this->longDate($versement->received_on)];
    }

    /** @return array<string, mixed> Contenu du reçu au moment du paiement */
    public function receiptData(Payment $payment): array
    {
        $payment = Payment::with('refunds', 'stay.person', 'stay.payments', 'allocations.invoice.lines', 'allocations.invoice.allocations.payment')->findOrFail($payment->id);

        return [
            'numero' => $payment->receipt_number,
            'date' => $this->longDate($payment->received_on),
            'locataire' => $payment->stay->person->fullName(),
            'montant' => Money::formatFull($payment->amount_cents),
            'en_lettres' => $this->inWords($payment->amount_cents),
            'factures' => $payment->allocations->map(fn (PaymentAllocation $part): array => [
                'numero' => $part->invoice->number,
                'libelle' => $part->invoice->lines->first()?->label,
                'montant' => Money::formatFull($part->amount_cents),
                'reste' => Money::formatFull($part->invoice->remaining()),
            ])->all(),
            'avance' => $payment->surplus() > 0 ? Money::formatFull($payment->surplus()) : null,
            'caution' => $this->depositOnArrival($payment),
        ];
    }

    /** « deux cent cinquante euros et cinquante centimes » */
    public function inWords(int $cents): string
    {
        $lettres = new NumberFormatter('fr_FR', NumberFormatter::SPELLOUT);
        $euros = intdiv($cents, 100);
        $reste = $cents % 100;
        $texte = $lettres->format($euros).($euros > 1 ? ' euros' : ' euro');

        return $reste === 0 ? $texte : $texte.' et '.$lettres->format($reste).($reste > 1 ? ' centimes' : ' centime');
    }

    private function longDate(CarbonImmutable $date): string
    {
        return $date->locale('fr')->isoFormat('Do MMMM YYYY');
    }

    /** Le reçu d'arrivée mentionne aussi la caution remise en espèces le même jour. */
    private function depositOnArrival(Payment $payment): ?string
    {
        if ($payment->stay->payments->first()?->id !== $payment->id) {
            return null;
        }
        $caution = Deposit::whereNull('cancelled_at')->where('stay_id', $payment->stay_id)
            ->where('method', PaymentMethod::Cash)->whereDate('received_on', $payment->received_on)->first();

        return $caution === null ? null : Money::formatFull($caution->amount_cents);
    }

    private function roomOn(Invoice $invoice): string
    {
        $occupations = $invoice->stay->occupations()->with('room.zone')->orderBy('from_date')->orderBy('id')->get();
        $occupation = $occupations->last(fn (StayRoom $ligne): bool => $ligne->from_date->lte($invoice->period_start)) ?? $occupations->first();

        return $occupation === null ? '' : "Chambre {$occupation->room->number} · {$occupation->room->zone->name}";
    }
}
