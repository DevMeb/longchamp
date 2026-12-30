<?php

namespace App\Hotel\Actions;

use App\Activity\Actions\LogActivity;
use App\Documents\Models\Document;
use App\Hotel\Enums\StayStatus;
use App\Hotel\Models\Person;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Sans autre séjour, la photo de la pièce d'identité n'a plus de raison d'être gardée. À appeler dans une transaction. */
class ForgetIdentityPhoto
{
    public function __construct(private readonly LogActivity $logActivity) {}

    public function handle(Person $person): void
    {
        if ($person->stays()->whereNot('status', StayStatus::Cancelled)->exists()) {
            return;
        }
        $photos = Document::where(['type' => 'identite', 'documentable_type' => $person->getMorphClass(), 'documentable_id' => $person->id])->get();
        $chemins = $photos->pluck('path')->all();
        $photos->each->delete();
        if ($chemins !== []) {
            $this->logActivity->handle('hotel.identite.effacee', $person);
        }
        DB::afterCommit(fn () => Storage::disk('local')->delete($chemins));
    }
}
