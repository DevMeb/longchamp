<?php

namespace App\Hotel\Actions;

use App\Hotel\Enums\OverpaymentDecision;
use App\Hotel\Models\Invoice;
use App\Hotel\Models\Payment;
use App\Hotel\Models\PaymentAllocation;
use App\Hotel\Models\Stay;

/**
 * Répartit l'argent sur les factures ouvertes, de la plus ancienne à la plus récente. Un paiement qui vient
 * d'être enregistré sert tout de suite ; l'argent en trop d'un ancien paiement ne sert que si le patron a
 * choisi de le garder pour la suite. À appeler dans une transaction, séjour verrouillé.
 */
class AllocatePayments
{
    public function handle(Stay $stay, ?Payment $nouveau = null): void
    {
        $payments = $stay->payments()->valid()->with(Payment::POUR_CALCULS)->get()
            ->filter(fn (Payment $payment): bool => $payment->id === $nouveau?->id || $payment->overpayment_decision === OverpaymentDecision::Keep);

        foreach ($payments as $payment) {
            $disponible = $payment->surplus();
            if ($disponible <= 0) {
                continue;
            }
            foreach ($stay->invoices()->valid()->with(Invoice::POUR_CALCULS)->get() as $invoice) {
                $part = min($disponible, $invoice->remaining());
                if ($part > 0) {
                    $this->add($payment, $invoice, $part);
                    $disponible -= $part;
                }
                if ($disponible === 0) {
                    break;
                }
            }
        }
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
