<?php

namespace App\Hotel\Actions;

use App\Activity\Actions\LogActivity;
use App\Hotel\Enums\OverpaymentDecision;
use App\Hotel\Enums\PayerKind;
use App\Hotel\Enums\PaymentMethod;
use App\Hotel\Enums\StayStatus;
use App\Hotel\HotelRuleException;
use App\Hotel\Jobs\ArchiveReceiptPdf;
use App\Hotel\Models\Invoice;
use App\Hotel\Models\Payment;
use App\Hotel\Models\Stay;
use App\Hotel\Services\HotelCalendar;
use App\Hotel\Services\HotelDocuments;
use App\Numbering\Actions\TakeNextNumber;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Enregistre un paiement du locataire ou de la CAF et le répartit sur les factures les plus anciennes.
 * $invoice :
 * facture que le locataire a dit payer, servie d'abord. Espèces : reçu numéroté. $submissionKey : un double envoi identique rend le paiement déjà enregistré.
 */
class RecordPayment
{
    public function __construct(
        private readonly TakeNextNumber $takeNextNumber,
        private readonly AllocatePayments $allocatePayments,
        private readonly LogActivity $logActivity,
        private readonly HotelDocuments $documents,
    ) {}

    public function handle(
        Stay $stay,
        PayerKind $payerKind,
        int $amountCents,
        PaymentMethod $method,
        ?CarbonImmutable $receivedOn = null,
        bool $keepSurplus = false,
        ?string $submissionKey = null,
        ?Invoice $invoice = null,
    ): Payment {
        $receivedOn ??= HotelCalendar::today();
        if ($amountCents <= 0) {
            throw new HotelRuleException('Le montant doit être plus grand que zéro.');
        }
        if ($receivedOn->gt(HotelCalendar::today())) {
            throw new HotelRuleException('Un paiement ne peut pas être daté dans le futur.');
        }

        return DB::transaction(function () use ($stay, $payerKind, $amountCents, $method, $receivedOn, $keepSurplus, $submissionKey, $invoice): Payment {
            $stay = Stay::query()->lockForUpdate()->findOrFail($stay->id);
            if ($stay->status === StayStatus::Cancelled) {
                throw new HotelRuleException('L’entrée de ce locataire a été annulée.');
            }

            if ($receivedOn->lt($stay->start_date->min(HotelCalendar::today()))) {
                throw new HotelRuleException('Cette date est avant son arrivée.');
            }
            $dejaLa = $submissionKey === null ? null : Payment::firstWhere('submission_key', $submissionKey);
            if ($dejaLa !== null) {
                $identique = $dejaLa->cancelled_at === null && $dejaLa->stay_id === $stay->id && $dejaLa->payer_kind === $payerKind
                    && $dejaLa->amount_cents === $amountCents && $dejaLa->method === $method && $dejaLa->received_on->equalTo($receivedOn);

                return $identique ? $dejaLa : throw new HotelRuleException('Ce formulaire a déjà servi. Rouvrez « Encaisser » et recommencez.');
            }

            if ($invoice !== null) {
                $invoice = $stay->invoices()->valid()->with(Invoice::POUR_CALCULS)->find($invoice->id);
                if ($invoice === null || $invoice->remaining() <= 0) {
                    throw new HotelRuleException('Cette facture n’est plus à payer. Rouvrez « Encaisser » et recommencez.');
                }
            }

            $payment = Payment::create([
                'stay_id' => $stay->id,
                'payer_kind' => $payerKind,
                'amount_cents' => $amountCents,
                'method' => $method,
                'received_on' => $receivedOn,
                'receipt_number' => $method === PaymentMethod::Cash ? $this->takeNextNumber->handle('recu', $receivedOn->year, 'R-') : null,
                'submission_key' => $submissionKey,
            ]);
            $this->allocatePayments->handle($stay, $payment, $invoice);

            $enTrop = $payment->load(Payment::POUR_CALCULS)->surplus();
            if ($keepSurplus && $enTrop > 0) {
                $payment->update(['overpayment_decision' => OverpaymentDecision::Keep, 'kept_cents' => $enTrop]);
            }
            $this->logActivity->handle('hotel.paiement.recu', $payment, after: [...$payment->only(['stay_id', 'payer_kind', 'amount_cents', 'method', 'receipt_number']), 'received_on' => $receivedOn->toDateString()]);

            if ($payment->receipt_number !== null) {
                $payment->update(['print_data' => $this->documents->receiptData($payment)]);
                ArchiveReceiptPdf::dispatch($payment)->afterCommit();
            }

            return $payment;
        });
    }
}
