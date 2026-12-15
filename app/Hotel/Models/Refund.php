<?php

namespace App\Hotel\Models;

use App\Hotel\Enums\PaymentMethod;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

#[Table('hotel_refunds')]
#[Fillable(['stay_id', 'payment_id', 'amount_cents', 'method', 'refunded_on', 'reason', 'cancelled_at'])]
class Refund extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['method' => PaymentMethod::class, 'refunded_on' => 'immutable_date', 'cancelled_at' => 'immutable_datetime'];
    }
}
