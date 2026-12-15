<?php

namespace App\Hotel\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Occupation d'une chambre par un séjour. Ligne ouverte (to_date vide) = occupation en cours ;
 * to_date = jour du départ ou du changement, où la chambre redevient libre.
 *
 * @property CarbonImmutable $from_date
 * @property CarbonImmutable|null $to_date
 */
#[Table('hotel_stay_rooms')]
#[Fillable(['stay_id', 'room_id', 'from_date', 'to_date'])]
class StayRoom extends Model
{
    /** @return BelongsTo<Stay, $this> */
    public function stay(): BelongsTo
    {
        return $this->belongsTo(Stay::class);
    }

    /** @return BelongsTo<Room, $this> */
    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['from_date' => 'immutable_date', 'to_date' => 'immutable_date'];
    }
}
