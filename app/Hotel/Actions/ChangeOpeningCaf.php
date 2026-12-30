<?php

namespace App\Hotel\Actions;

use App\Activity\Actions\LogActivity;
use App\Hotel\Enums\InvoiceKind;
use App\Hotel\Enums\PayerKind;
use App\Hotel\Enums\StayStatus;
use App\Hotel\HotelRuleException;
use App\Hotel\Models\Invoice;
use App\Hotel\Models\Payment;
use App\Hotel\Models\Stay;
use App\Hotel\Services\Standing;
use App\Money\Money;
use Illuminate\Support\Facades\DB;

/** Corrige la part de la CAF dans la dette d'avant l'application, écrite à l'entrée. Le total de la dette ne change pas. */
class ChangeOpeningCaf
{
    public function __construct(private readonly LogActivity $logActivity) {}

    /** Dette encore ouverte dont la part se corrige : après un versement de la CAF, le vrai montant est connu. */
    public static function openingInvoice(Stay $stay): ?Invoice
    {
        if ($stay->status !== StayStatus::Active
            || $stay->payments->contains(fn (Payment $payment): bool => $payment->cancelled_at === null && $payment->payer_kind === PayerKind::Caf)) {
            return null;
        }

        return $stay->invoices->first(fn (Invoice $invoice): bool => $invoice->kind === InvoiceKind::OpeningBalance && $invoice->remaining() > 0);
    }

    public function handle(Stay $stay, int $cents): void
    {
        DB::transaction(function () use ($stay, $cents): void {
            $stay = Stay::query()->lockForUpdate()->with(Standing::RELATIONS)->findOrFail($stay->id);
            $dette = self::openingInvoice($stay)
                ?? throw new HotelRuleException('Cette dette est payée, ou la CAF a déjà versé : sa part ne se change plus.');
            if ($cents < 0 || $cents > $dette->total()) {
                throw new HotelRuleException('La part de la CAF ne peut pas dépasser ce qui était dû avant l’appli ('.Money::format($dette->total()).').');
            }

            $avant = $stay->opening_caf_due_cents;
            // Montant d'un mois corrigé aussi : il dit combien de versements sont attendus pour cette dette
            $stay->update(['opening_caf_due_cents' => $cents, 'opening_caf_cents' => $stay->usualCafAmount()]);
            if ($cents !== $avant) {
                $this->logActivity->handle('hotel.sejour.caf_dette', $stay, ['amount_cents' => $avant], ['amount_cents' => $cents]);
            }
        });
    }
}
