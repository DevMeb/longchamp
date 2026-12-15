<?php

namespace App\Hotel\Services;

use App\Documents\Actions\ArchivePdf;
use App\Documents\Models\Document;
use App\Hotel\Enums\PayerKind;
use App\Hotel\Enums\PaymentMethod;
use App\Hotel\Models\Deposit;
use App\Hotel\Models\Invoice;
use App\Hotel\Models\Payment;
use App\Hotel\Models\PaymentAllocation;
use App\Hotel\Models\StayRoom;
use App\Money\Money;
use Illuminate\Support\Facades\Cache;
use LogicException;
use NumberFormatter;

/** PDF de l'hôtel. Le premier appel produit et archive ; les suivants rendent le document archivé. */
class HotelDocuments
{
    public function __construct(private readonly ArchivePdf $archivePdf) {}

    public function invoice(Invoice $invoice, bool $nouvelleVersion = false): Document
    {
        return $this->once("facture-{$invoice->id}", function () use ($invoice, $nouvelleVersion): Document {
            $archive = $invoice->documents()->orderByDesc('version')->first();
            if ($archive !== null && ! $nouvelleVersion) {
                return $archive;
            }
            $invoice = Invoice::with([...Invoice::POUR_CALCULS, 'stay.person'])->findOrFail($invoice->id);

            return $this->archivePdf->handle($invoice, 'facture', $invoice->number, 'pdf.facture', [
                'facture' => $invoice,
                'locataire' => $invoice->stay->person->fullName(),
                'chambre' => $this->roomOn($invoice),
                'parCaf' => $invoice->paid(PayerKind::Caf),
                'parLocataire' => $invoice->paid() - $invoice->paid(PayerKind::Caf),
            ]);
        });
    }

    public function receipt(Payment $payment): Document
    {
        return $this->once("recu-{$payment->id}", function () use ($payment): Document {
            $archive = $payment->documents()->orderByDesc('version')->first();
            if ($archive !== null) {
                return $archive;
            }
            $payment = Payment::with('stay.person', 'stay.payments', 'allocations.invoice.lines', 'allocations.invoice.allocations.payment')->findOrFail($payment->id);
            $numero = $payment->receipt_number ?? throw new LogicException('Seul un paiement en espèces a un reçu.');

            return $this->archivePdf->handle($payment, 'recu', $numero, 'pdf.recu', [
                'paiement' => $payment,
                'locataire' => $payment->stay->person->fullName(),
                'enLettres' => $this->inWords($payment->amount_cents),
                'factures' => $payment->allocations->filter(fn (PaymentAllocation $part): bool => $part->invoice->cancelled_at === null),
                'avance' => $payment->surplus(),
                'caution' => $this->depositOnArrival($payment),
            ]);
        });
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

    /** Le reçu d'arrivée mentionne aussi la caution remise en espèces le même jour. */
    private function depositOnArrival(Payment $payment): ?string
    {
        if ($payment->stay->payments->first()?->id !== $payment->id) {
            return null;
        }
        $caution = Deposit::whereNull('cancelled_at')->where('stay_id', $payment->stay_id)
            ->where('method', PaymentMethod::Cash)->whereDate('received_on', $payment->received_on)->first();

        return $caution === null ? null : Money::format($caution->amount_cents);
    }

    private function roomOn(Invoice $invoice): string
    {
        $occupations = $invoice->stay->occupations()->with('room.zone')->orderBy('from_date')->orderBy('id')->get();
        $occupation = $occupations->last(fn (StayRoom $ligne): bool => $ligne->from_date->lte($invoice->period_start)) ?? $occupations->first();

        return $occupation === null ? '' : "Chambre {$occupation->room->number} · {$occupation->room->zone->name}";
    }

    /**
     * Un seul archivage à la fois : le worker et l'ouverture par le patron peuvent arriver ensemble.
     *
     * @param  callable(): Document  $produire
     */
    private function once(string $cle, callable $produire): Document
    {
        return Cache::lock("pdf.{$cle}", 60)->block(20, $produire(...));
    }
}
