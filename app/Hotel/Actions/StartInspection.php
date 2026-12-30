<?php

namespace App\Hotel\Actions;

use App\Hotel\Enums\InspectionDirection;
use App\Hotel\Enums\InspectionElement;
use App\Hotel\Enums\ItemState;
use App\Hotel\Enums\StayStatus;
use App\Hotel\HotelRuleException;
use App\Hotel\Models\Inspection;
use App\Hotel\Models\Stay;
use Illuminate\Support\Facades\DB;

/** Commence l'état des lieux d'entrée de la chambre actuelle, tout sur « Bon », une clé et un badge, ou reprend celui qui existe. */
class StartInspection
{
    public function handle(Stay $stay): Inspection
    {
        return DB::transaction(function () use ($stay): Inspection {
            $stay = Stay::query()->lockForUpdate()->findOrFail($stay->id);
            $occupation = $stay->status === StayStatus::Active ? $stay->currentOccupation : null;
            if ($occupation === null) {
                throw new HotelRuleException('Ce locataire est parti.');
            }

            $existant = $occupation->inspections()->valid()->where('direction', InspectionDirection::Entry)->first();
            if ($existant !== null) {
                return $existant;
            }

            $inspection = Inspection::create(['stay_room_id' => $occupation->id, 'direction' => InspectionDirection::Entry, 'keys_count' => Inspection::REMIS, 'badges_count' => Inspection::REMIS]);
            foreach (InspectionElement::for($occupation->room) as $position => $element) {
                $inspection->items()->create(['element' => $element, 'label' => $element->label(), 'position' => $position, 'state' => ItemState::Good]);
            }

            return $inspection;
        });
    }
}
