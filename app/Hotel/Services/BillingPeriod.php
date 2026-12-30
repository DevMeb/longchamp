<?php

namespace App\Hotel\Services;

use Carbon\CarbonImmutable;

/**
 * Périodes de facturation, de date à date et sans prorata : du 12 au 11 du mois suivant. Pour un jour 29,
 * 30 ou 31 absent du mois, la période commence le dernier jour du mois, puis revient au jour habituel.
 */
final readonly class BillingPeriod
{
    private function __construct(
        public CarbonImmutable $start,
        public CarbonImmutable $end,
    ) {}

    /** Période n° $index (0 = la première, qui commence à $first). */
    public static function at(CarbonImmutable $first, int $billingDay, int $index): self
    {
        $debut = $index === 0 ? $first : self::dayOf($first->startOfMonth()->addMonths($index), $billingDay);
        $suivante = self::dayOf($first->startOfMonth()->addMonths($index + 1), $billingDay);

        return new self($debut, $suivante->subDay());
    }

    /** Première échéance à partir d'un jour donné, ce jour compris (reprise d'un locataire). */
    public static function nextDueDate(CarbonImmutable $from, int $billingDay): CarbonImmutable
    {
        $ceMois = self::dayOf($from->startOfMonth(), $billingDay);

        return $ceMois->gte($from) ? $ceMois : self::dayOf($from->startOfMonth()->addMonth(), $billingDay);
    }

    /** Période qui contient un jour donné. */
    public static function containing(CarbonImmutable $jour, int $billingDay): self
    {
        $suivante = self::nextDueDate($jour->addDay(), $billingDay);

        return new self(self::dayOf($suivante->startOfMonth()->subMonth(), $billingDay), $suivante->subDay());
    }

    private static function dayOf(CarbonImmutable $premierDuMois, int $jour): CarbonImmutable
    {
        return $premierDuMois->setDay(min($jour, $premierDuMois->daysInMonth));
    }
}
