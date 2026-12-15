<?php

namespace App\Hotel\Models;

use App\Hotel\Enums\CafStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Situation CAF d'un séjour à partir d'une date. Aucun montant : l'APL varie d'un mois à l'autre.
 *
 * @property CafStatus $status
 * @property CarbonImmutable $effective_from
 */
#[Table('hotel_stay_caf_statuses')]
#[Fillable(['stay_id', 'status', 'effective_from'])]
class StayCafStatus extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['status' => CafStatus::class, 'effective_from' => 'immutable_date'];
    }
}
