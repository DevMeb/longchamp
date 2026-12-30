<?php

namespace App\Hotel\Models;

use App\Documents\FileTitle;
use App\Documents\Models\Document;
use App\Hotel\Enums\DepositSettlement;
use App\Hotel\Enums\PaymentMethod;
use App\Hotel\Policies\HotelPolicy;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Caution : à part, jamais comptée comme un loyer. Son règlement (rendue, gardée) vient à la sortie. Un nouvel
 * arrivant a une « demande de dépôt de garantie » numérotée (number, print_data) ; un locataire déjà là, non.
 *
 * @property PaymentMethod|null $method
 * @property CarbonImmutable|null $received_on Vide : demandée, pas encore reçue (réservation)
 * @property DepositSettlement|null $settlement
 * @property CarbonImmutable|null $settled_on
 * @property CarbonImmutable|null $cancelled_at
 * @property array<string, mixed>|null $print_data
 */
#[Table('hotel_deposits')]
#[UsePolicy(HotelPolicy::class)]
#[Fillable(['stay_id', 'number', 'amount_cents', 'method', 'received_on', 'settlement', 'returned_cents', 'kept_cents', 'kept_reason', 'settled_on', 'print_data', 'cancelled_at'])]
class Deposit extends Model
{
    /** @return BelongsTo<Stay, $this> */
    public function stay(): BelongsTo
    {
        return $this->belongsTo(Stay::class);
    }

    /** @return MorphMany<Document, $this> */
    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable');
    }

    /** « DEPOT DE GARANTIE MARTIN JANVIER 2027 » */
    public function fileTitle(): string
    {
        return FileTitle::from("dépôt de garantie {$this->stay->person->last_name} {$this->stay->start_date->locale('fr')->isoFormat('MMMM YYYY')}");
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['method' => PaymentMethod::class, 'settlement' => DepositSettlement::class, 'received_on' => 'immutable_date', 'settled_on' => 'immutable_date', 'print_data' => 'array', 'cancelled_at' => 'immutable_datetime'];
    }
}
