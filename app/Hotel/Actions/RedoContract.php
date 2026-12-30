<?php

namespace App\Hotel\Actions;

use App\Activity\Actions\LogActivity;
use App\Hotel\Enums\StayStatus;
use App\Hotel\HotelRuleException;
use App\Hotel\Models\Contract;
use App\Hotel\Models\Stay;
use Illuminate\Support\Facades\DB;

/** « Refaire le contrat » : l'ancien est remplacé mais reste lisible, un nouveau est à signer, avec un autre numéro. */
class RedoContract
{
    public function __construct(private readonly LogActivity $logActivity) {}

    public function handle(Contract $contract): void
    {
        DB::transaction(function () use ($contract): void {
            $stay = Stay::query()->lockForUpdate()->findOrFail($contract->stay_id);
            $contract = Contract::findOrFail($contract->id);
            if ($contract->cancelled_at !== null) {
                return;
            }
            if ($stay->status !== StayStatus::Active) {
                throw new HotelRuleException('Ce locataire est parti : son contrat ne se refait plus.');
            }
            $contract->update(['cancelled_at' => now()]);
            $this->logActivity->handle('hotel.contrat.remplace', $contract, after: ['number' => $contract->number]);
        });
    }
}
