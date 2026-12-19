<?php

namespace App\Hotel\Actions;

use App\Hotel\Enums\ItemState;
use App\Hotel\Models\Inspection;
use App\Hotel\Models\InspectionItem;

/** Enregistre un changement de l'état des lieux, dès que le patron touche l'écran. */
class UpdateInspection
{
    public function keys(Inspection $inspection, int $count): void
    {
        $inspection->edited(fn (Inspection $actuel): bool => $actuel->update(['keys_count' => $count]));
    }

    public function item(InspectionItem $item, ItemState $state, ?string $note): void
    {
        $item->inspection->edited(fn (Inspection $actuel): bool => $actuel->items()->findOrFail($item->id)->update(['state' => $state, 'note' => $note]));
    }
}
