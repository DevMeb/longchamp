<?php

namespace App\Hotel\Actions;

use App\Activity\Actions\LogActivity;
use App\Documents\Models\Document;
use App\Hotel\HotelRuleException;
use App\Hotel\Models\Inspection;
use Illuminate\Support\Facades\DB;

/**
 * « Refaire l'état des lieux » : l'ancien est remplacé mais reste lisible ; le nouveau reprend son contenu, sans
 * signature. Les photos reprises sont de nouvelles lignes vers les mêmes fichiers (voir RemoveInspectionPhoto).
 */
class RedoInspection
{
    public function __construct(private readonly LogActivity $logActivity) {}

    public function handle(Inspection $inspection): Inspection
    {
        return DB::transaction(function () use ($inspection): Inspection {
            $ancien = $inspection->lock();
            if (! $ancien->isClosed() || $ancien->cancelled_at !== null) {
                throw new HotelRuleException('Seul un état des lieux terminé peut être refait.');
            }
            $ancien->assertStillThere();

            $ancien->update(['cancelled_at' => now()]);
            $nouveau = Inspection::create(['stay_room_id' => $ancien->stay_room_id, 'direction' => $ancien->direction, 'keys_count' => $ancien->keys_count]);
            foreach ($ancien->items()->with('photos')->get() as $item) {
                $copie = $nouveau->items()->create($item->only(['element', 'label', 'position', 'state', 'note']));
                $item->photos->each(fn (Document $photo) => $photo->replicate()->fill(['documentable_id' => $copie->id])->save());
            }
            $this->logActivity->handle('hotel.etat_lieux.refait', $nouveau, ['id' => $ancien->id], ['id' => $nouveau->id]);

            return $nouveau;
        });
    }
}
