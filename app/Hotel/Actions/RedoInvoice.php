<?php

namespace App\Hotel\Actions;

use App\Activity\Actions\LogActivity;
use App\Hotel\Enums\InvoiceKind;
use App\Hotel\Enums\StayStatus;
use App\Hotel\HotelRuleException;
use App\Hotel\Models\Invoice;
use App\Hotel\Models\InvoiceLine;
use App\Hotel\Models\Payment;
use App\Hotel\Models\Stay;
use Illuminate\Support\Facades\DB;

/**
 * « Refaire la facture » annulée par erreur : même période, mêmes lignes, nouveau numéro ; si le loyer ou la
 * chambre ont changé depuis l'annulation, les nouveaux. L'ancienne reste annulée. L'argent reçu sur l'ancienne, s'il est encore disponible, passe sur la nouvelle.
 */
class RedoInvoice
{
    public function __construct(
        private readonly IssueInvoice $issueInvoice,
        private readonly AllocatePayments $allocatePayments,
        private readonly LogActivity $logActivity,
        private readonly CreateDueInvoices $createDueInvoices,
        private readonly ReissueInvoices $reissueInvoices,
    ) {}

    public function handle(Invoice $annulee): Invoice
    {
        return DB::transaction(function () use ($annulee): Invoice {
            $stay = Stay::query()->lockForUpdate()->findOrFail($annulee->stay_id);
            if ($stay->status === StayStatus::Cancelled) {
                throw new HotelRuleException('L’entrée de ce locataire a été annulée.');
            }
            $annulee = Invoice::with('lines', 'allocations')->findOrFail($annulee->id);

            if ($annulee->cancelled_at === null) {
                throw new HotelRuleException('Cette facture n’est pas annulée.');
            }
            if ($annulee->kind === InvoiceKind::Extra) {
                throw new HotelRuleException('Une facture divers ne se refait pas : faites-en une nouvelle.');
            }
            if ($stay->invoices()->valid()->where('kind', $annulee->kind)->whereDate('period_start', $annulee->period_start)->exists()) {
                throw new HotelRuleException('Cette période a déjà une autre facture.');
            }

            $nouvelle = $this->issueInvoice->handle($stay, $annulee->kind, $annulee->period_start, $annulee->period_end, $this->lines($stay, $annulee));

            foreach ($annulee->allocations as $ancienne) {
                $payment = Payment::with(Payment::POUR_CALCULS)->findOrFail($ancienne->payment_id);
                $part = min($ancienne->amount_cents, $payment->surplus(), Invoice::with(Invoice::POUR_CALCULS)->findOrFail($nouvelle->id)->remaining());
                if ($part > 0) {
                    $this->allocatePayments->add($payment, $nouvelle, $part);
                }
            }
            $this->reissueInvoices->followPayments($stay);
            $this->logActivity->handle('hotel.facture.refaite', $nouvelle, ['number' => $annulee->number], ['number' => $nouvelle->number]);

            return $nouvelle;
        });
    }

    /** @return list<array{label: string, amount_cents: int}> */
    private function lines(Stay $stay, Invoice $annulee): array
    {
        $loyer = $stay->rentOn($annulee->period_start);
        $changeDepuis = $loyer?->created_at?->gte($annulee->cancelled_at)
            || $stay->occupations()->where('created_at', '>=', $annulee->cancelled_at)->whereDate('from_date', '<=', $annulee->period_start)->exists();

        if ($annulee->kind === InvoiceKind::Rent && $loyer !== null && $changeDepuis) {
            return [[
                'label' => $this->createDueInvoices->label($stay, $annulee->period_start, $annulee->period_end),
                'amount_cents' => $loyer->amount_cents,
            ]];
        }

        return array_values($annulee->lines->map(fn (InvoiceLine $ligne): array => ['label' => $ligne->label, 'amount_cents' => $ligne->amount_cents])->all());
    }
}
