<?php

namespace App\Hotel\Models;

use App\Hotel\Enums\DepositSettlement;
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
 * @property DepositSettlement|null $settlement
 * @property CarbonImmutable|null $settled_on
 */
#[Table('hotel_deposits')]
#[Fillable(['stay_id', 'amount_cents', 'method', 'received_on', 'settlement', 'returned_cents', 'kept_cents', 'kept_reason', 'settled_on', 'cancelled_at'])]
class Deposit extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['method' => PaymentMethod::class, 'settlement' => DepositSettlement::class, 'received_on' => 'immutable_date', 'settled_on' => 'immutable_date', 'cancelled_at' => 'immutable_datetime'];
    }
}
