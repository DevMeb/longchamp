<?php

namespace App\Hotel\Actions;

use App\Hotel\Enums\InvoiceKind;
use App\Hotel\Enums\PayerKind;
use App\Hotel\Models\Invoice;
use App\Hotel\Models\Payment;
use App\Hotel\Models\PaymentAllocation;
use App\Hotel\Models\Stay;

/**
 * Répartit l'argent sur les factures ouvertes, de la plus ancienne à la plus récente. Un paiement qui vient
 * d'être enregistré sert tout de suite ; l'argent en trop d'un ancien paiement ne sert que si le patron a
 * choisi de le garder pour la suite, et dans la limite du montant gardé. Le PDF d'une facture
 * soldée, ou qui ne l'est plus, est refait. À appeler dans une transaction, séjour verrouillé.
 */
class AllocatePayments
{
    public function __construct(private readonly ReissueInvoices $reissueInvoices) {}

    /** $dAbord : facture que le locataire a dit payer ; le reste de ce nouveau paiement suit la règle habituelle. */
    public function handle(Stay $stay, ?Payment $nouveau = null, ?Invoice $dAbord = null): void
    {
        $payments = $stay->payments()->valid()->with(Payment::POUR_CALCULS)->get()
            ->filter(fn (Payment $payment): bool => $payment->id === $nouveau?->id || $payment->kept() > 0);

        foreach ($payments as $payment) {
            $estNouveau = $payment->id === $nouveau?->id;
            $depart = $disponible = $estNouveau ? $payment->surplus() : $payment->kept();
            $factures = $stay->invoices()->valid()->with(Invoice::POUR_CALCULS)->get();
            if ($estNouveau && $dAbord !== null) {
                $factures = $factures->sortBy(fn (Invoice $invoice): int => $invoice->is($dAbord) ? 0 : 1);
            }
            // L'APL paie un loyer, jamais une perte ou un dégât
            if ($payment->payer_kind === PayerKind::Caf) {
                $factures = $factures->where('kind', '!=', InvoiceKind::Extra);
            }
            foreach ($factures as $invoice) {
                $part = min($disponible, $invoice->remaining());
                if ($part > 0) {
                    $this->add($payment, $invoice, $part);
                    $disponible -= $part;
                }
                if ($disponible === 0) {
                    break;
                }
            }
            if (! $estNouveau && $disponible < $depart) {
                $payment->update(['kept_cents' => $disponible]);
            }
        }
        $this->reissueInvoices->followPayments($stay);
    }

    /** Ajoute une part ; complète celle qui existe déjà entre ce paiement et cette facture. */
    public function add(Payment $payment, Invoice $invoice, int $cents): void
    {
        $part = PaymentAllocation::firstOrNew(
            ['payment_id' => $payment->id, 'invoice_id' => $invoice->id],
            ['amount_cents' => 0],
        );
        $part->amount_cents += $cents;
        $part->save();
    }
}
