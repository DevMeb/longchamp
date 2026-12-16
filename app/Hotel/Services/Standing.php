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
 * Où en est un locataire, en séparant ce qu'il doit et ce qu'on attend de la CAF. Séjour à charger avec
 * Standing::RELATIONS.
 *
 * La CAF verse après coup (vers le 5 du mois suivant) et l'argent va toujours sur la facture la plus
 * ancienne, quel que soit le payeur : la part du locataire pour avril peut donc solder mars. On raisonne
 * donc par séjour, mois par mois de versement attendu, et non facture par facture ; sinon un locataire qui a
 * payé sa part paraîtrait en retard.
 */
final readonly class Standing
{
    public const array RELATIONS = [
        'invoices.lines', 'invoices.allocations.payment', 'payments.allocations.invoice', 'payments.refunds', 'cafStatuses', 'rents',
    ];

    /** @param  array<int, int>  $expected */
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
        /** Part attendue de la CAF sur chaque facture ouverte. */
        private array $expected,
    ) {}

    public static function of(Stay $stay): self
    {
        $today = HotelCalendar::today();
        $ouvertes = $stay->invoices->filter(fn (Invoice $invoice): bool => $invoice->remaining() > 0);
        $attendu = self::expectedByInvoice($stay, $today);

        return new self(
            balance: (int) $ouvertes->sum(fn (Invoice $invoice): int => $invoice->remaining()),
            fromCaf: array_sum($attendu),
            late: (int) $ouvertes->filter(fn (Invoice $invoice): bool => $invoice->isLate($today))
                ->sum(fn (Invoice $invoice): int => $invoice->remaining() - ($attendu[$invoice->id] ?? 0)),
            credit: $stay->credit(),
            undecided: (int) $stay->payments->sum(fn (Payment $payment): int => $payment->undecided()),
            expected: $attendu,
        );
    }

    /** Ce que le locataire a lui-même à payer, échéances à venir comprises. */
    public function fromTenant(): int
    {
        return $this->balance - $this->fromCaf;
    }

    public function expectedFor(Invoice $invoice): int
    {
        return $this->expected[$invoice->id] ?? 0;
    }

    /** Tout le reste de cette facture est-il attendu de la CAF ? */
    public function waitsOnlyForCaf(Invoice $invoice): bool
    {
        return $invoice->remaining() > 0 && ($this->expected[$invoice->id] ?? 0) === $invoice->remaining();
    }

    /**
     * Chaque mois encore attendu compte pour un versement habituel. Il couvre d'abord sa facture ; si le
     * locataire l'a déjà en partie payée avec sa part suivante, le reste couvre les factures plus récentes.
     *
     * @return array<int, int> Facture → centimes attendus de la CAF
     */
    private static function expectedByInvoice(Stay $stay, CarbonImmutable $today): array
    {
        $habituel = $stay->usualCafAmount();
        if ($habituel === null) {
            return [];
        }

        $factures = $stay->invoices->whereNull('cancelled_at')->sortBy([['period_start', 'asc'], ['id', 'asc']])->values();
        $libre = $factures->mapWithKeys(fn (Invoice $invoice): array => [$invoice->id => $invoice->remaining()])->all();
        $attendu = [];

        foreach ($factures as $index => $invoice) {
            $reste = self::isExpected($stay, $invoice, $today) ? $habituel : 0;
            foreach ($factures->slice($index) as $couverte) {
                $part = min($reste, $libre[$couverte->id]);
                if ($part > 0) {
                    $attendu[$couverte->id] = ($attendu[$couverte->id] ?? 0) + $part;
                    $libre[$couverte->id] -= $part;
                    $reste -= $part;
                }
            }
        }

        return $attendu;
    }

    /**
     * Attend-on encore le versement de la CAF pour ce mois ? Non le mois d'arrivée (carence), non si elle a
     * versé depuis le début du mois suivant, non après le jour de marge de ce mois-là. Le solde de départ d'un
     * locataire repris compte aussi : il comprend le versement CAF du mois passé, pas encore arrivé.
     */
    private static function isExpected(Stay $stay, Invoice $invoice, CarbonImmutable $today): bool
    {
        return $today->lte(self::cafLimit($invoice)) && self::cafHasNotPaid($stay, $invoice);
    }

    /**
     * Versements de la CAF en retard : jour de marge passé, rien reçu depuis, et il reste à payer. La facture
     * du mois peut être soldée : la part suivante du locataire est allée dessus, et c'est la suivante qui reste ouverte.
     *
     * @return list<Invoice>
     */
    public static function cafOverdue(Stay $stay): array
    {
        $today = HotelCalendar::today();
        $reste = $stay->usualCafAmount() !== null && $stay->balance() > 0;

        return array_values($stay->invoices
            ->filter(fn (Invoice $invoice): bool => $invoice->cancelled_at === null && ($reste || $invoice->remaining() > 0) && $today->gt(self::cafLimit($invoice)) && self::cafHasNotPaid($stay, $invoice))
            ->all());
    }

    /** Jour de marge, le mois d'après : la CAF verse vers le 5 pour le mois passé. */
    public static function cafLimit(Invoice $invoice): CarbonImmutable
    {
        return $invoice->period_start->startOfMonth()->addMonth()->setDay(Establishment::current()->caf_late_day);
    }

    private static function cafHasNotPaid(Stay $stay, Invoice $invoice): bool
    {
        $moisSuivant = $invoice->period_start->startOfMonth()->addMonth();

        return in_array($invoice->kind, [InvoiceKind::Rent, InvoiceKind::OpeningBalance], true)
            && ! $invoice->period_start->equalTo($stay->start_date)
            && $stay->cafStatusOn($invoice->period_start) === CafStatus::PaidToHotel
            && ! $stay->payments->contains(fn (Payment $payment): bool => $payment->cancelled_at === null
                && $payment->payer_kind === PayerKind::Caf && $payment->received_on->gte($moisSuivant));
    }
}
