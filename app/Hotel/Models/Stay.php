<?php

namespace App\Hotel\Models;

use App\Hotel\Enums\StayKind;
use App\Hotel\Enums\StayStatus;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\Hotel\StayFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property CarbonImmutable $start_date
 * @property CarbonImmutable $billing_starts_on
 * @property CarbonImmutable|null $planned_end_date
 * @property CarbonImmutable|null $end_date
 */
#[Table('hotel_stays')]
#[Fillable(['person_id', 'kind', 'status', 'start_date', 'billing_day', 'billing_starts_on', 'planned_end_date', 'end_date', 'opening_balance_cents'])]
#[UseFactory(StayFactory::class)]
class Stay extends Model
{
    /** @use HasFactory<StayFactory> */
    use HasFactory;

    /** @return BelongsTo<Person, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    /** @return HasMany<StayRoom, $this> */
    public function occupations(): HasMany
    {
        return $this->hasMany(StayRoom::class);
    }

    /** @return HasMany<StayRent, $this> */
    public function rents(): HasMany
    {
        return $this->hasMany(StayRent::class)->orderBy('effective_from');
    }

    /** Loyer en vigueur à une date : la dernière ligne qui a commencé. */
    public function rentOn(CarbonInterface $date): ?StayRent
    {
        return $this->rents->last(fn (StayRent $rent): bool => $rent->effective_from->toDateString() <= $date->toDateString());
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'kind' => StayKind::class,
            'status' => StayStatus::class,
            'start_date' => 'immutable_date',
            'billing_starts_on' => 'immutable_date',
            'planned_end_date' => 'immutable_date',
            'end_date' => 'immutable_date',
        ];
    }
}
