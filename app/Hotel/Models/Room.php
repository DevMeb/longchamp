<?php

namespace App\Hotel\Models;

use App\Hotel\Enums\StayStatus;
use App\Hotel\HotelRuleException;
use App\Hotel\Policies\RoomPolicy;
use Database\Factories\Hotel\RoomFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\RouteKey;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Chambre. Zone et équipements sont fixes (commande chambres:saisir), le numéro se change par chambres:renommer ; le patron ne change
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

    /** Au-delà, c'est une faute de frappe (virgule oubliée) : 5 000 €. */
    public const int PRIX_MAXIMUM_CENTS = 500_000;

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

    /**
     * Ligne ouverte = chambre occupée : la même règle que la contrainte d'unicité de la base.
     *
     * @return HasOne<StayRoom, $this>
     */
    public function currentOccupation(): HasOne
    {
        return $this->hasOne(StayRoom::class)->whereNull('to_date');
    }

    /** Une réservation tient aussi la chambre : sa ligne est ouverte dès la réservation. */
    public function assertFree(): void
    {
        $occupation = $this->currentOccupation()->with('stay')->first();
        if ($occupation !== null) {
            throw new HotelRuleException("La chambre {$this->number} est déjà ".($occupation->stay->status === StayStatus::Planned ? 'réservée' : 'occupée').'.');
        }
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
