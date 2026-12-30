<?php

namespace App\Hotel\Actions;

use App\Activity\Actions\LogActivity;
use App\Documents\Actions\StorePhoto;
use App\Documents\UnreadableImage;
use App\Hotel\Enums\InspectionMode;
use App\Hotel\HotelRuleException;
use App\Hotel\Models\Contract;
use App\Hotel\Models\Stay;
use Illuminate\Support\Facades\DB;

/** Photo d'une page du contrat signé sur papier. La première le termine. */
class AddContractPage
{
    public const int MAXIMUM = 10;

    public function __construct(
        private readonly StorePhoto $storePhoto,
        private readonly LogActivity $logActivity,
    ) {}

    public function handle(Contract $contract, string $contenu): void
    {
        DB::transaction(function () use ($contract, $contenu): void {
            Stay::query()->lockForUpdate()->findOrFail($contract->stay_id);
            $contract = Contract::findOrFail($contract->id);
            if ($contract->mode !== InspectionMode::Paper || $contract->cancelled_at !== null) {
                throw new HotelRuleException('Ce contrat n’est pas à signer sur papier.');
            }
            if ($contract->pages()->count() >= self::MAXIMUM) {
                throw new HotelRuleException('Pas plus de '.self::MAXIMUM.' pages.');
            }

            if ($contract->completed_at === null) {
                $contract->update(['completed_at' => now()]);
            }
            $this->logActivity->handle('hotel.contrat.papier', $contract);
            // En dernier : si la base refuse quelque chose, aucun fichier ne reste
            try {
                $this->storePhoto->handle($contract, Contract::PAGE, 'contrats', $contenu);
            } catch (UnreadableImage) {
                throw new HotelRuleException('Cette photo est illisible. Reprenez-la.');
            }
        });
    }
}
