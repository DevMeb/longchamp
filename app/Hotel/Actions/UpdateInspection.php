<?php

namespace App\Hotel\Actions;

use App\Hotel\Enums\ItemState;
use App\Hotel\Models\Inspection;
use App\Hotel\Models\InspectionItem;
use Illuminate\Support\Facades\DB;

/** Enregistre un changement de l'état des lieux, dès que le patron touche l'écran. */
class UpdateInspection
{
    public function keys(Inspection $inspection, int $count): void
    {
        DB::transaction(fn () => $inspection->lockForEdit()->update(['keys_count' => $count]));
    }

    public function item(InspectionItem $item, ItemState $state, ?string $note): void
    {
        DB::transaction(function () use ($item, $state, $note): void {
            $item->inspection->lockForEdit();
            $item->update(['state' => $state, 'note' => $note]);
        });
    }
}
