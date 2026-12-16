<?php

namespace App\Hotel\Models;

use App\Hotel\Enums\PaymentMethod;
use App\Hotel\Policies\HotelPolicy;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Model;

/** @property CarbonImmutable $refunded_on */
#[Table('hotel_refunds')]
#[UsePolicy(HotelPolicy::class)]
#[Fillable(['stay_id', 'payment_id', 'amount_cents', 'method', 'refunded_on', 'reason', 'cancelled_at'])]
class Refund extends Model
{
    public const string TROP_PERCU = 'overpayment';

    public const string MOIS_PAYE_D_AVANCE = 'prepaid_period';

    public const string CAUTION = 'deposit';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['method' => PaymentMethod::class, 'refunded_on' => 'immutable_date', 'cancelled_at' => 'immutable_datetime'];
    }
}
