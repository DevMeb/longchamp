<?php

namespace App\Hotel\Actions;

use App\Hotel\Enums\InspectionDirection;
use App\Hotel\Enums\InspectionElement;
use App\Hotel\Enums\ItemState;
use App\Hotel\Enums\StayStatus;
use App\Hotel\HotelRuleException;
use App\Hotel\Models\Inspection;
use App\Hotel\Models\InspectionItem;
use App\Hotel\Models\Stay;
use App\Hotel\Models\StayRoom;
use Illuminate\Support\Facades\DB;

/**
 * Commence un état des lieux, ou reprend celui qui existe. À l'entrée : tout sur « Bon », une clé et un badge. À la
 * sortie : l'état d'entrée, le patron ne touche que ce qui a changé.
 */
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

            return $this->existing($occupation, InspectionDirection::Entry) ?? $this->create($occupation, InspectionDirection::Entry, null);
        });
    }

    /** $occupation : chambre quittée, après un changement de chambre. Vide : sa chambre actuelle, ou la dernière. */
    public function forExit(Stay $stay, ?StayRoom $occupation = null): Inspection
    {
        return DB::transaction(function () use ($stay, $occupation): Inspection {
            $stay = Stay::query()->lockForUpdate()->findOrFail($stay->id);
            $occupation = $occupation === null
                ? $stay->occupations()->orderByDesc('from_date')->orderByDesc('id')->first()
                : $stay->occupations()->find($occupation->id);
            if ($occupation === null || ! in_array($stay->status, [StayStatus::Active, StayStatus::Ended], true)) {
                throw new HotelRuleException('Pas d’état des lieux de sortie pour ce séjour.');
            }

            return $this->existing($occupation, InspectionDirection::Exit)
                ?? $this->create($occupation, InspectionDirection::Exit, $this->existing($occupation, InspectionDirection::Entry, closed: true));
        });
    }

    private function existing(StayRoom $occupation, InspectionDirection $direction, bool $closed = false): ?Inspection
    {
        return $occupation->inspections()->valid()->where('direction', $direction)->when($closed, fn ($query) => $query->whereNotNull('closed_at'))->first();
    }

    private function create(StayRoom $occupation, InspectionDirection $direction, ?Inspection $entry): Inspection
    {
        $inspection = Inspection::create([
            'stay_room_id' => $occupation->id, 'direction' => $direction,
            'keys_count' => $entry->keys_count ?? Inspection::REMIS, 'badges_count' => $entry->badges_count ?? Inspection::REMIS,
        ]);
        $etats = $entry === null ? [] : $entry->items->mapWithKeys(fn (InspectionItem $item): array => [$item->element->value => $item->state])->all();
        foreach (InspectionElement::for($occupation->room) as $position => $element) {
            $inspection->items()->create(['element' => $element, 'label' => $element->label(), 'position' => $position, 'state' => $etats[$element->value] ?? ItemState::Good]);
        }

        return $inspection;
    }
}
