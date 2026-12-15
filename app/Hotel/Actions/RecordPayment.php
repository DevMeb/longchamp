<?php

namespace App\Hotel\Actions;

use App\Activity\Actions\LogActivity;
use App\Hotel\Enums\OverpaymentDecision;
use App\Hotel\Enums\PayerKind;
use App\Hotel\Enums\PaymentMethod;
use App\Hotel\HotelRuleException;
use App\Hotel\Jobs\ArchiveReceiptPdf;
use App\Hotel\Models\Payment;
use App\Hotel\Models\Stay;
use App\Hotel\Services\HotelCalendar;
use App\Numbering\Actions\TakeNextNumber;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Enregistre un paiement du locataire ou de la CAF et le répartit sur les factures les plus anciennes.
 * Espèces : reçu numéroté. $submissionKey : un double envoi rend le paiement déjà enregistré.
 */
class RecordPayment
{
    public function __construct(
        private readonly TakeNextNumber $takeNextNumber,
        private readonly AllocatePayments $allocatePayments,
        private readonly LogActivity $logActivity,
    ) {}

    public function handle(
        Stay $stay,
        PayerKind $payerKind,
        int $amountCents,
        PaymentMethod $method,
        ?CarbonImmutable $receivedOn = null,
        ?OverpaymentDecision $surplus = null,
        ?string $submissionKey = null,
    ): Payment {
        $receivedOn ??= HotelCalendar::today();
        if ($amountCents <= 0) {
            throw new HotelRuleException('Le montant doit être plus grand que zéro.');
        }
        if ($receivedOn->gt(HotelCalendar::today())) {
            throw new HotelRuleException('Un paiement ne peut pas être daté dans le futur.');
        }

        return DB::transaction(function () use ($stay, $payerKind, $amountCents, $method, $receivedOn, $surplus, $submissionKey): Payment {
            $stay = Stay::query()->lockForUpdate()->findOrFail($stay->id);

            $dejaLa = $submissionKey === null ? null : Payment::firstWhere('submission_key', $submissionKey);
            if ($dejaLa !== null) {
                return $dejaLa;
            }

            $payment = Payment::create([
                'stay_id' => $stay->id,
                'payer_kind' => $payerKind,
                'amount_cents' => $amountCents,
                'method' => $method,
                'received_on' => $receivedOn,
                'receipt_number' => $method === PaymentMethod::Cash ? $this->takeNextNumber->handle('recu', $receivedOn->year, 'R-') : null,
                'overpayment_decision' => $surplus,
                'submission_key' => $submissionKey,
            ]);
            $this->allocatePayments->handle($stay, $payment);
            $this->logActivity->handle('hotel.paiement.recu', $payment, after: $payment->only(['stay_id', 'payer_kind', 'amount_cents', 'method', 'receipt_number']));

            if ($payment->receipt_number !== null) {
                ArchiveReceiptPdf::dispatch($payment)->afterCommit();
            }

            return $payment;
        });
    }
}
