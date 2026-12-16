<?php

namespace App\Hotel\Actions;

use App\Activity\Actions\LogActivity;
use App\Hotel\Enums\StayStatus;
use App\Hotel\HotelRuleException;
use App\Hotel\Models\Stay;
use App\Hotel\Services\HotelCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Départ annoncé pour plus tard : rien ne change d'ici là (la chambre reste occupée), mais aucune facture ne se
 * crée pour une période qui commence après, et une alerte prévient la veille. Date vide = départ annulé.
 */
class PlanDeparture
{
    public function __construct(private readonly LogActivity $logActivity) {}

    public function handle(Stay $stay, ?CarbonImmutable $date): void
    {
        $today = HotelCalendar::today();
        if ($date !== null && ($date->lte($today) || $date->gt($today->addYear()))) {
            throw new HotelRuleException('Cette date de départ n’est pas possible.');
        }

        DB::transaction(function () use ($stay, $date): void {
            $stay = Stay::query()->lockForUpdate()->findOrFail($stay->id);
            if ($stay->status !== StayStatus::Active) {
                throw new HotelRuleException('Ce locataire est déjà parti.');
            }
            $stay->update(['planned_end_date' => $date]);
            $this->logActivity->handle('hotel.sejour.depart_prevu', $stay, after: ['planned_end_date' => $date?->toDateString()]);
        });
    }
}
