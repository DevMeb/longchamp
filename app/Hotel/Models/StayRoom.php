<?php

namespace App\Hotel\Models;

use App\Hotel\Enums\StayStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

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

    /** @return HasMany<Inspection, $this> */
    public function inspections(): HasMany
    {
        return $this->hasMany(Inspection::class);
    }

    /**
     * Sans les entrées faites par erreur : elles n'ont jamais occupé la chambre.
     *
     * @param  Builder<$this>  $query
     */
    #[Scope]
    protected function real(Builder $query): void
    {
        $query->whereHas('stay', fn (Builder $stay) => $stay->whereNot('status', StayStatus::Cancelled));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['from_date' => 'immutable_date', 'to_date' => 'immutable_date'];
    }
}
