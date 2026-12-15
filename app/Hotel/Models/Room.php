<?php

namespace App\Hotel\Models;

use App\Hotel\Enums\StayStatus;
use App\Hotel\Policies\RoomPolicy;
use Database\Factories\Hotel\RoomFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\RouteKey;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Chambre. Numéro, zone et équipements sont fixes (commande chambres:saisir) ; le patron ne change
 * que le prix proposé, qui ne touche jamais le loyer d'un occupant (il appartient au séjour).
 * Libre ou occupée : toujours déduit des séjours, jamais stocké.
 */
#[Table('hotel_rooms')]
#[Fillable(['number', 'zone_id', 'private_wc', 'shared_kitchen_wc', 'max_occupants', 'price_single_cents', 'price_double_cents'])]
#[UseFactory(RoomFactory::class)]
#[UsePolicy(RoomPolicy::class)]
#[RouteKey('number')]
class Room extends Model
{
    /** @use HasFactory<RoomFactory> */
    use HasFactory;

    /** @return BelongsTo<Zone, $this> */
    public function zone(): BelongsTo
    {
        return $this->belongsTo(Zone::class);
    }

    /** @return HasMany<StayRoom, $this> */
    public function occupations(): HasMany
    {
        return $this->hasMany(StayRoom::class);
    }

    /** @return HasOne<StayRoom, $this> */
    public function currentOccupation(): HasOne
    {
        return $this->hasOne(StayRoom::class)
            ->whereNull('to_date')
            ->whereHas('stay', fn (Builder $stay) => $stay->where('status', StayStatus::Active));
    }

    public function equipment(): string
    {
        return match (true) {
            $this->private_wc => 'WC dans la chambre',
            $this->shared_kitchen_wc => 'Cuisine et WC partagés',
            default => 'Sans WC',
        };
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['private_wc' => 'boolean', 'shared_kitchen_wc' => 'boolean'];
    }
}
