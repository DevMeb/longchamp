<?php

namespace App\Hotel\Services;

use Carbon\CarbonImmutable;

/** Dates telles que le patron les lit. */
final class FrenchDates
{
    /** « 5 janv. » */
    public static function day(CarbonImmutable $date): string
    {
        return $date->locale('fr')->isoFormat('Do MMM');
    }

    /** « 5 janv. 2027 » */
    public static function full(CarbonImmutable $date): string
    {
        return $date->locale('fr')->isoFormat('Do MMM YYYY');
    }

    /** « 12 janv. → 11 févr. » */
    public static function period(CarbonImmutable $from, CarbonImmutable $to): string
    {
        return self::day($from).' → '.self::day($to);
    }
}
