<?php

namespace App\Hotel\Services;

use Carbon\CarbonImmutable;

/**
 * Le jour de l'hôtel (Paris), sous la même forme que les dates lues en base : minuit UTC. Comparer une
 * date de la base à now() ou à minuit heure de Paris se tromperait d'un jour.
 */
final class HotelCalendar
{
    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::parse(now(config('site.timezone'))->toDateString(), 'UTC');
    }
}
