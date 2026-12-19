<?php

namespace App\Hotel\Actions;

use App\Documents\Actions\StorePhoto;
use App\Documents\Models\Document;
use App\Documents\UnreadableImage;
use App\Hotel\HotelRuleException;
use App\Hotel\Models\InspectionItem;
use Illuminate\Support\Facades\DB;

/** Ajoute la photo d'un élément. Le nombre est limité : elles sont toutes imprimées dans le PDF. */
class AddInspectionPhoto
{
    public const int PAR_ELEMENT = 2;

    public const int PAR_ETAT_DES_LIEUX = 20;

    public function __construct(private readonly StorePhoto $storePhoto) {}

    public function handle(InspectionItem $item, string $contenu): Document
    {
        return DB::transaction(function () use ($item, $contenu): Document {
            $inspection = $item->inspection->lockForEdit();
            if ($item->photos()->count() >= self::PAR_ELEMENT) {
                throw new HotelRuleException('Pas plus de '.self::PAR_ELEMENT.' photos par élément.');
            }
            if ($inspection->photos()->count() >= self::PAR_ETAT_DES_LIEUX) {
                throw new HotelRuleException('Pas plus de '.self::PAR_ETAT_DES_LIEUX.' photos.');
            }

            try {
                return $this->storePhoto->handle($item, InspectionItem::PHOTO, 'etats-des-lieux', $contenu);
            } catch (UnreadableImage) {
                throw new HotelRuleException('Cette photo est illisible. Reprenez-la.');
            }
        });
    }
}
