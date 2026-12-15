<?php

namespace App\Hotel\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Loyer d'un séjour à partir d'une date. Changer le loyer = ajouter une ligne.
 *
 * @property CarbonImmutable $effective_from
 * @property CarbonImmutable|null $effective_to
 */
#[Table('hotel_stay_rents')]
#[Fillable(['stay_id', 'amount_cents', 'unit', 'occupants', 'effective_from', 'effective_to'])]
class StayRent extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['effective_from' => 'immutable_date', 'effective_to' => 'immutable_date'];
    }
}
