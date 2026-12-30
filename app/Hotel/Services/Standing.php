<?php

namespace App\Hotel\Services;

use App\Hotel\Enums\InvoiceKind;
use App\Hotel\Models\Invoice;
use App\Hotel\Models\Stay;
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

    /**
     * @param  array<int, int>  $expected
     * @param  array<int, int>  $overdue
     */
    private function __construct(
        /** Reste à payer, toutes factures ouvertes. */
        public int $balance,
        /** Part du reste attendue de la CAF, dans les temps. */
        public int $fromCaf,
        /** Ce que la CAF aurait déjà dû verser (jour de marge passé). Le locataire n'y est pour rien. */
        public int $cafLate,
        /** Part du locataire dont l'échéance est passée. */
        public int $late,
        /** Argent en trop : total, puis part sur laquelle le patron doit choisir. */
        public int $credit,
        public int $undecided,
        /** @var list<array{invoice: Invoice, limit: CarbonImmutable, amount: int}> Mois que la CAF n'a pas versés, en retard */
        public array $cafLateMonths,
        /** Part attendue de la CAF sur chaque facture ouverte. */
        private array $expected,
        /** Part en retard de la CAF sur chaque facture ouverte. */
        private array $overdue,
    ) {}

    public static function of(Stay $stay): self
    {
        $today = HotelCalendar::today();
        $factures = $stay->invoices->whereNull('cancelled_at')->sortBy([['period_start', 'asc'], ['id', 'asc']])->values();
        $ouvertes = $factures->filter(fn (Invoice $invoice): bool => $invoice->remaining() > 0);
        $balance = (int) $ouvertes->sum(fn (Invoice $invoice): int => $invoice->remaining());

        $caf = CafSchedule::of($stay);
        $enRetard = array_values(array_filter($caf->unpaid, fn (array $mois): bool => $today->gt($mois['limit'])));
        $dansLesTemps = array_filter($caf->unpaid, fn (array $mois): bool => $today->lte($mois['limit']));

        $libre = $factures->mapWithKeys(fn (Invoice $invoice): array => [$invoice->id => $invoice->remaining()])->all();
        // La part de la CAF ne couvre jamais une facture divers
        $loyers = $factures->where('kind', '!=', InvoiceKind::Extra)->values();
        $attendu = [];
        foreach ($dansLesTemps as $mois) {
            // Le versement couvre d'abord sa facture ; si le locataire l'a déjà en partie payée avec sa part
            // suivante, le reste couvre les factures plus récentes
            $depuis = $loyers->search(fn (Invoice $invoice): bool => $invoice->id === $mois['invoice']->id);
            self::cover($mois['amount'], $loyers->slice((int) $depuis)->modelKeys(), $libre, $attendu);
        }
        $retardCaf = [];
        self::cover((int) array_sum(array_column($enRetard, 'amount')), $loyers->modelKeys(), $libre, $retardCaf);
        $totalRetardCaf = array_sum($retardCaf);

        return new self(
            balance: $balance,
            fromCaf: array_sum($attendu),
            cafLate: $totalRetardCaf,
            late: (int) $ouvertes->filter(fn (Invoice $invoice): bool => $invoice->isLate($today))
                ->sum(fn (Invoice $invoice): int => $invoice->remaining() - ($attendu[$invoice->id] ?? 0) - ($retardCaf[$invoice->id] ?? 0)),
            credit: $stay->credit(),
            undecided: $stay->undecidedCredit(),
            // Le locataire a pu payer lui-même la part de la CAF : seulement les mois où il manque de l'argent.
            // Montant d'habitude inconnu : les mois dont la facture est ouverte
            cafLateMonths: self::monthsMissing($enRetard, $totalRetardCaf),
            expected: $attendu,
            overdue: $retardCaf,
        );
    }

    /**
     * @param  list<array{invoice: Invoice, limit: CarbonImmutable, amount: int}>  $mois
     * @return list<array{invoice: Invoice, limit: CarbonImmutable, amount: int}>
     */
    private static function monthsMissing(array $mois, int $cents): array
    {
        $manquants = [];
        foreach ($mois as $un) {
            if ($un['amount'] === 0 ? $un['invoice']->remaining() > 0 : $cents > 0) {
                $manquants[] = $un;
                $cents -= $un['amount'];
            }
        }

        return $manquants;
    }

    /** Ce que le locataire a lui-même à payer, échéances à venir comprises. */
    public function fromTenant(): int
    {
        return $this->balance - $this->fromCaf - $this->cafLate;
    }

    /** Part du locataire sur cette facture. */
    public function tenantPartOf(Invoice $invoice): int
    {
        return $invoice->remaining() - ($this->expected[$invoice->id] ?? 0) - ($this->overdue[$invoice->id] ?? 0);
    }

    /** Tout le reste de cette facture est-il attendu de la CAF, dans les temps ? */
    public function waitsOnlyForCaf(Invoice $invoice): bool
    {
        return $invoice->remaining() > 0 && ($this->expected[$invoice->id] ?? 0) === $invoice->remaining();
    }

    /**
     * Répartit une somme sur des factures, dans l'ordre, sans dépasser ce qui y reste.
     *
     * @param  array<array-key, int|string>  $factures  identifiants
     * @param  array<int, int>  $libre
     * @param  array<int, int>  $parts
     */
    private static function cover(int $cents, array $factures, array &$libre, array &$parts): void
    {
        foreach ($factures as $cle) {
            $id = (int) $cle;
            $part = min($cents, $libre[$id] ?? 0);
            if ($part > 0) {
                $parts[$id] = ($parts[$id] ?? 0) + $part;
                $libre[$id] -= $part;
                $cents -= $part;
            }
        }
    }
}
