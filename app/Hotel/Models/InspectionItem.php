<?php

namespace App\Hotel\Models;

use App\Documents\Models\Document;
use App\Hotel\Enums\InspectionElement;
use App\Hotel\Enums\ItemState;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Une ligne d'un état des lieux : un élément de la chambre, son état, une remarque et ses photos.
 *
 * @property InspectionElement $element
 * @property ItemState $state
 */
#[Table('hotel_inspection_items')]
#[Fillable(['inspection_id', 'element', 'label', 'position', 'state', 'note'])]
class InspectionItem extends Model
{
    public const string PHOTO = 'etat_des_lieux_photo';

    /** @return BelongsTo<Inspection, $this> */
    public function inspection(): BelongsTo
    {
        return $this->belongsTo(Inspection::class);
    }

    /** @return MorphMany<Document, $this> */
    public function photos(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable')->where('type', self::PHOTO)->orderBy('id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['element' => InspectionElement::class, 'state' => ItemState::class, 'position' => 'integer'];
    }
}
