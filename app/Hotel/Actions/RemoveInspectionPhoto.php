<?php

namespace App\Hotel\Actions;

use App\Documents\Models\Document;
use App\Hotel\Models\Inspection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Retire une photo avant la fin. Son fichier reste s'il sert à un état des lieux refait (RedoInspection). */
class RemoveInspectionPhoto
{
    public function handle(Inspection $inspection, Document $photo): void
    {
        DB::transaction(function () use ($inspection, $photo): void {
            $inspection->lockForEdit();
            $photo->delete();
            if (Document::where('path', $photo->path)->doesntExist()) {
                DB::afterCommit(fn () => Storage::disk('local')->delete($photo->path));
            }
        });
    }
}
