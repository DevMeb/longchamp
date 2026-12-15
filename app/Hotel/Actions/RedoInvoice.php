<?php

namespace App\Hotel\Actions;

use App\Activity\Actions\LogActivity;
use App\Hotel\HotelRuleException;
use App\Hotel\Models\Invoice;
use App\Hotel\Models\InvoiceLine;
use App\Hotel\Models\Payment;
use App\Hotel\Models\Stay;
use Illuminate\Support\Facades\DB;

/**
 * « Refaire la facture » annulée par erreur : même période, mêmes lignes, nouveau numéro. L'ancienne reste
 * annulée. L'argent reçu sur l'ancienne, s'il est encore disponible, passe sur la nouvelle.
 */
class RedoInvoice
{
    public function __construct(
        private readonly IssueInvoice $issueInvoice,
        private readonly AllocatePayments $allocatePayments,
        private readonly LogActivity $logActivity,
    ) {}

    public function handle(Invoice $annulee): Invoice
    {
        return DB::transaction(function () use ($annulee): Invoice {
            $stay = Stay::query()->lockForUpdate()->findOrFail($annulee->stay_id);
            $annulee = Invoice::with('lines', 'allocations')->findOrFail($annulee->id);

            if ($annulee->cancelled_at === null) {
                throw new HotelRuleException('Cette facture n’est pas annulée.');
            }
            if ($stay->invoices()->valid()->where('kind', $annulee->kind)->whereDate('period_start', $annulee->period_start)->exists()) {
                throw new HotelRuleException('Cette période a déjà une autre facture.');
            }

            $nouvelle = $this->issueInvoice->handle($stay, $annulee->kind, $annulee->period_start, $annulee->period_end, array_values(
                $annulee->lines->map(fn (InvoiceLine $ligne): array => ['label' => $ligne->label, 'amount_cents' => $ligne->amount_cents])->all(),
            ));

            foreach ($annulee->allocations as $ancienne) {
                $payment = Payment::with(Payment::POUR_CALCULS)->findOrFail($ancienne->payment_id);
                $part = min($ancienne->amount_cents, $payment->surplus(), Invoice::with(Invoice::POUR_CALCULS)->findOrFail($nouvelle->id)->remaining());
                if ($part > 0) {
                    $this->allocatePayments->add($payment, $nouvelle, $part);
                }
            }
            $this->logActivity->handle('hotel.facture.refaite', $nouvelle, ['number' => $annulee->number], ['number' => $nouvelle->number]);

            return $nouvelle;
        });
    }
}
