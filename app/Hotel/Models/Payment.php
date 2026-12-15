<?php

namespace App\Hotel\Models;

use App\Documents\Models\Document;
use App\Hotel\Enums\OverpaymentDecision;
use App\Hotel\Enums\PayerKind;
use App\Hotel\Enums\PaymentMethod;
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
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Argent reçu. « Je me suis trompé » = cancelled_at : il reste visible et ne compte plus.
 *
 * @property PayerKind $payer_kind
 * @property PaymentMethod|null $method
 * @property OverpaymentDecision|null $overpayment_decision
 * @property CarbonImmutable $received_on
 * @property CarbonImmutable|null $cancelled_at
 * @property array<string, mixed>|null $print_data
 */
#[Table('hotel_payments')]
#[UsePolicy(HotelPolicy::class)]
#[Fillable(['stay_id', 'payer_kind', 'organization_id', 'amount_cents', 'method', 'received_on', 'receipt_number', 'note', 'overpayment_decision', 'kept_cents', 'print_data', 'submission_key', 'cancelled_at'])]
class Payment extends Model
{
    /** Relations nécessaires au calcul du trop-perçu. */
    public const array POUR_CALCULS = ['allocations.invoice', 'refunds'];

    /** @return BelongsTo<Stay, $this> */
    public function stay(): BelongsTo
    {
        return $this->belongsTo(Stay::class);
    }

    /** @return HasMany<PaymentAllocation, $this> */
    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class);
    }

    /** @return HasMany<Refund, $this> */
    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }

    /** @return MorphMany<Document, $this> */
    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable');
    }

    /** @param  Builder<$this>  $query */
    #[Scope]
    protected function valid(Builder $query): void
    {
        $query->whereNull('cancelled_at');
    }

    /**
     * Argent en trop : ni utilisé par une facture valable, ni rendu. Une facture annulée rend ce qu'elle
     * avait reçu.
     */
    public function surplus(): int
    {
        if ($this->cancelled_at !== null) {
            return 0;
        }

        $utilise = $this->allocations->filter(fn (PaymentAllocation $part): bool => $part->invoice->cancelled_at === null)->sum('amount_cents');
        $rendu = $this->refunds->whereNull('cancelled_at')->sum('amount_cents');

        return $this->amount_cents - (int) $utilise - (int) $rendu;
    }

    /** Part de l'argent en trop gardée pour les prochaines factures, par décision du patron. */
    public function kept(): int
    {
        return min($this->kept_cents, $this->surplus());
    }

    /** Argent en trop sur lequel le patron n'a encore rien décidé. */
    public function undecided(): int
    {
        return $this->surplus() - $this->kept();
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'payer_kind' => PayerKind::class,
            'method' => PaymentMethod::class,
            'overpayment_decision' => OverpaymentDecision::class,
            'received_on' => 'immutable_date',
            'cancelled_at' => 'immutable_datetime',
            'print_data' => 'array',
        ];
    }
}
