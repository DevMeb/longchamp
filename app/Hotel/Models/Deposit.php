<?php

namespace App\Hotel\Models;

use App\Hotel\Enums\PaymentMethod;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Caution : à part, jamais comptée comme un loyer. Son règlement (rendue, gardée) vient à la sortie.
 *
 * @property PaymentMethod $method
 * @property CarbonImmutable $received_on
 */
#[Table('hotel_deposits')]
#[Fillable(['stay_id', 'amount_cents', 'method', 'received_on', 'cancelled_at'])]
class Deposit extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['method' => PaymentMethod::class, 'received_on' => 'immutable_date', 'cancelled_at' => 'immutable_datetime'];
    }
}
