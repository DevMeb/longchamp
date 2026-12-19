<?php

namespace App\Hotel\Actions;

use App\Activity\Actions\LogActivity;
use App\Documents\Actions\StorePhoto;
use App\Documents\Models\Document;
use App\Documents\UnreadableImage;
use App\Hotel\Enums\InspectionMode;
use App\Hotel\HotelRuleException;
use App\Hotel\Models\Inspection;
use Illuminate\Support\Facades\DB;

/** Photo d'une page signée sur papier. La première termine l'état des lieux, même si le locataire est déjà parti. */
class AddSignedPage
{
    public const int MAXIMUM = 5;

    public function __construct(
        private readonly StorePhoto $storePhoto,
        private readonly LogActivity $logActivity,
    ) {}

    public function handle(Inspection $inspection, string $contenu): Document
    {
        return DB::transaction(function () use ($inspection, $contenu): Document {
            $inspection = $inspection->lock();
            if ($inspection->mode !== InspectionMode::Paper || $inspection->cancelled_at !== null) {
                throw new HotelRuleException('Cet état des lieux n’est pas à signer sur papier.');
            }
            if ($inspection->pages()->count() >= self::MAXIMUM) {
                throw new HotelRuleException('Pas plus de '.self::MAXIMUM.' pages.');
            }

            if (! $inspection->isDone()) {
                $inspection->update(['completed_at' => now()]);
            }
            $this->logActivity->handle('hotel.etat_lieux.papier', $inspection);

            // En dernier : si la base refuse quelque chose, aucun fichier ne reste
            try {
                return $this->storePhoto->handle($inspection, Inspection::PAGE, 'etats-des-lieux', $contenu);
            } catch (UnreadableImage) {
                throw new HotelRuleException('Cette photo est illisible. Reprenez-la.');
            }
        });
    }
}
