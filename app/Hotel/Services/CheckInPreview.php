<?php

namespace App\Hotel\Services;

use App\Hotel\Enums\StayStatus;
use App\Hotel\Models\Person;
use App\Hotel\Models\Stay;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/** Ce que l'écran « Faire entrer » annonce avant d'enregistrer. */
class CheckInPreview
{
    /**
     * Périodes de facturation d'une arrivée à une date, ou d'une reprise ($jour donné) à partir d'aujourd'hui.
     *
     * @return array{jour: int, premiere_le: string, periodes: list<string>}|null
     */
    public function periods(string $date, ?int $jour): ?array
    {
        if ($jour !== null && ($jour < 1 || $jour > 31)) {
            return null;
        }
        $debut = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1 && strtotime($date) !== false
            ? CarbonImmutable::parse($date, 'UTC')
            : HotelCalendar::today();
        $debut = $jour === null ? $debut : BillingPeriod::nextDueDate(HotelCalendar::today(), $jour);
        $jour ??= $debut->day;

        return [
            'jour' => $jour,
            'premiere_le' => FrenchDates::full($debut),
            'periodes' => array_map(function (int $index) use ($debut, $jour): string {
                $periode = BillingPeriod::at($debut, $jour, $index);

                return FrenchDates::period($periode->start, $periode->end);
            }, [0, 1, 2]),
        ];
    }

    /**
     * « Déjà venu ? » : personnes sans séjour en cours, avec leur nom complet pour les reconnaître.
     *
     * @return list<array{id: int, prenom: string, nom: string, parti: string|null, doit_cents: int}>
     */
    public function formerTenants(): array
    {
        return array_values(Person::query()
            ->whereNull('anonymized_at')
            ->whereHas('stays', fn (Builder $stay) => $stay->where('status', StayStatus::Ended))
            ->whereDoesntHave('stays', fn (Builder $stay) => $stay->where('status', StayStatus::Active))
            ->with(['stays', ...array_map(fn (string $relation): string => "stays.{$relation}", Standing::RELATIONS)])->orderBy('last_name')->get()
            ->map(function (Person $person): array {
                $fin = $person->stays->map(fn (Stay $stay): ?CarbonImmutable => $stay->end_date)->filter()->max();

                return [
                    'id' => $person->id,
                    'prenom' => $person->first_name,
                    'nom' => $person->last_name,
                    'parti' => $fin?->locale('fr')->isoFormat('MMMM YYYY'),
                    'doit_cents' => (int) $person->stays->where('status', StayStatus::Ended)->sum(fn (Stay $stay): int => Standing::of($stay)->fromTenant()),
                ];
            })->all());
    }
}
