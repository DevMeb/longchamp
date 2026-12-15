<?php

namespace App\Hotel\Services;

use App\Hotel\Enums\CafStatus;
use App\Hotel\Enums\InvoiceKind;
use App\Hotel\Enums\PayerKind;
use App\Hotel\Models\Invoice;
use App\Hotel\Models\Payment;
use App\Hotel\Models\Stay;
use App\Settings\Models\Establishment;
use Carbon\CarbonImmutable;

/**
 * Où en est un locataire, en séparant ce qu'il doit et ce qu'on attend de la CAF. La part attendue est une
 * estimation (son dernier versement) : elle n'est jamais un retard avant le jour de marge, et redevient
 * « à payer » ensuite. Séjour à charger avec Standing::RELATIONS.
 */
final readonly class Standing
{
    public const array RELATIONS = [
        'invoices.lines', 'invoices.allocations.payment', 'payments.allocations.invoice', 'payments.refunds', 'cafStatuses', 'rents',
    ];

    private function __construct(
        /** Reste à payer, toutes factures ouvertes. */
        public int $balance,
        /** Part du reste attendue de la CAF. */
        public int $fromCaf,
        /** Part du locataire dont l'échéance est passée. */
        public int $late,
        /** Argent en trop : total, puis part sur laquelle le patron doit choisir. */
        public int $credit,
        public int $undecided,
    ) {}

    public static function of(Stay $stay): self
    {
        $today = HotelCalendar::today();
        $ouvertes = $stay->invoices->filter(fn (Invoice $invoice): bool => $invoice->remaining() > 0);
        $attendu = $ouvertes->mapWithKeys(fn (Invoice $invoice): array => [$invoice->id => self::expectedFromCaf($stay, $invoice, $today)]);

        return new self(
            balance: (int) $ouvertes->sum(fn (Invoice $invoice): int => $invoice->remaining()),
            fromCaf: (int) $attendu->sum(),
            late: (int) $ouvertes->filter(fn (Invoice $invoice): bool => $invoice->isLate($today))
                ->sum(fn (Invoice $invoice): int => $invoice->remaining() - $attendu[$invoice->id]),
            credit: $stay->credit(),
            undecided: (int) $stay->payments->sum(fn (Payment $payment): int => $payment->undecided()),
        );
    }

    /** Ce que le locataire a lui-même à payer, échéances à venir comprises. */
    public function fromTenant(): int
    {
        return $this->balance - $this->fromCaf;
    }

    /**
     * La CAF verse après coup, vers le 5 du mois suivant : on l'attend jusqu'au jour de marge de ce mois-là.
     * Rien n'est attendu le mois d'arrivée (carence) ni tant qu'elle n'a jamais versé.
     */
    public static function expectedFromCaf(Stay $stay, Invoice $invoice, CarbonImmutable $today): int
    {
        $habituel = $stay->usualCafAmount();
        $limite = $invoice->period_start->startOfMonth()->addMonth()->setDay(Establishment::current()->caf_late_day);

        if ($habituel === null || $invoice->kind !== InvoiceKind::Rent || $invoice->paid(PayerKind::Caf) > 0 || $today->gt($limite)
            || $stay->cafStatusOn($invoice->period_start) !== CafStatus::PaidToHotel
            || $invoice->period_start->equalTo($stay->start_date)) {
            return 0;
        }

        return min($habituel, $invoice->remaining());
    }
}
