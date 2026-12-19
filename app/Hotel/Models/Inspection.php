<?php

namespace App\Hotel\Models;

use App\Documents\Models\Document;
use App\Hotel\Enums\InspectionDirection;
use App\Hotel\Enums\InspectionMode;
use App\Hotel\Policies\HotelPolicy;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * État des lieux d'une chambre pour une occupation. Figé (closed_at) quand le patron le termine : il ne change
 * plus, une erreur se corrige en le refaisant.
 *
 * @property InspectionDirection $direction
 * @property InspectionMode|null $mode
 * @property array<string, mixed>|null $print_data
 * @property CarbonImmutable|null $closed_at
 * @property CarbonImmutable|null $completed_at
 * @property CarbonImmutable|null $cancelled_at
 */
#[Table('hotel_inspections')]
#[UsePolicy(HotelPolicy::class)]
#[Fillable(['stay_room_id', 'direction', 'keys_count', 'mode', 'refusal_reason', 'signature_path', 'signature_sha256', 'print_data', 'closed_at', 'completed_at', 'cancelled_at'])]
class Inspection extends Model
{
    /** @return BelongsTo<StayRoom, $this> */
    public function occupation(): BelongsTo
    {
        return $this->belongsTo(StayRoom::class, 'stay_room_id');
    }

    /** @return HasMany<InspectionItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(InspectionItem::class)->orderBy('position');
    }

    /** @param  Builder<$this>  $query */
    #[Scope]
    protected function valid(Builder $query): void
    {
        $query->whereNull('cancelled_at');
    }

    public function isClosed(): bool
    {
        return $this->closed_at !== null;
    }

    public function isDone(): bool
    {
        return $this->completed_at !== null;
    }

    /** Empreinte de ce que le locataire relit avant de signer : clés, états, remarques et photos. */
    public function fingerprint(): string
    {
        return hash('sha256', (string) json_encode([
            $this->keys_count,
            $this->items()->with('photos')->get()->map(fn (InspectionItem $item): array => [
                $item->element->value, $item->state->value, $item->note, $item->photos->map(fn (Document $photo): int => $photo->id)->all(),
            ])->all(),
        ]));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'direction' => InspectionDirection::class,
            'mode' => InspectionMode::class,
            'keys_count' => 'integer',
            'print_data' => 'array',
            'closed_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
        ];
    }
}
