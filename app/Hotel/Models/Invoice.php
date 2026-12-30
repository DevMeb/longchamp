<?php

namespace App\Hotel\Models;

use App\Documents\FileTitle;
use App\Documents\Models\Document;
use App\Hotel\Enums\InvoiceKind;
use App\Hotel\Enums\PayerKind;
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
 * Facture. Son montant est la somme de ses lignes ; payé et reste dû se calculent, jamais stockés.
 * Annulée, elle garde son numéro, sa date et son motif, et ne compte plus.
 *
 * @property InvoiceKind $kind
 * @property CarbonImmutable $period_start
 * @property CarbonImmutable $period_end
 * @property CarbonImmutable $issue_date
 * @property CarbonImmutable $due_date
 * @property CarbonImmutable|null $cancelled_at
 * @property array<string, mixed>|null $print_data
 */
#[Table('hotel_invoices')]
#[UsePolicy(HotelPolicy::class)]
#[Fillable(['number', 'stay_id', 'bill_to', 'organization_id', 'period_start', 'period_end', 'issue_date', 'due_date', 'kind', 'note', 'submission_key', 'cancelled_at', 'cancel_reason', 'print_data'])]
class Invoice extends Model
{
    /** Type des photos d'une facture divers */
    public const string PHOTO = 'facture_photo';

    /** Relations nécessaires aux calculs : les charger pour une liste. */
    public const array POUR_CALCULS = ['lines', 'allocations.payment'];

    /** @return BelongsTo<Stay, $this> */
    public function stay(): BelongsTo
    {
        return $this->belongsTo(Stay::class);
    }

    /** @return HasMany<InvoiceLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(InvoiceLine::class);
    }

    /** @return HasMany<PaymentAllocation, $this> */
    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class);
    }

    /** @return MorphMany<Document, $this> PDF archivés */
    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable')->where('type', 'facture');
    }

    /** @return MorphMany<Document, $this> Photos jointes à une facture divers */
    public function photos(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable')->where('type', self::PHOTO)->orderBy('id');
    }

    /** @param  Builder<$this>  $query */
    #[Scope]
    protected function valid(Builder $query): void
    {
        $query->whereNull('cancelled_at');
    }

    /** « FACTURE MARTIN JANVIER 2027 » : nom du PDF et titre du partage. */
    public function fileTitle(): string
    {
        $sorte = match ($this->kind) {
            InvoiceKind::OpeningBalance => ' reste du',
            InvoiceKind::Extra => ' divers',
            default => '',
        };

        return FileTitle::from("facture {$this->stay->person->last_name}{$sorte} {$this->period_start->locale('fr')->isoFormat('MMMM YYYY')}");
    }

    /**
     * Tuteur à qui l'envoyer ; la facture, elle, reste au nom du locataire. Rien pour une facture annulée.
     *
     * @return array{nom: string, adresses: list<string>, sejour: int}|null
     */
    public function guardianToSend(): ?array
    {
        return $this->cancelled_at === null ? $this->stay->guardianToSend() : null;
    }

    /** « 2027-0004 MARTIN » : à écrire sur le virement, pour reconnaître qui a payé. */
    public function transferReference(): string
    {
        return $this->number.' '.mb_strtoupper($this->stay->person->last_name);
    }

    public function total(): int
    {
        return (int) $this->lines->sum('amount_cents');
    }

    /** Payé, tous payeurs confondus ou pour un seul. Un paiement annulé ne compte pas. */
    public function paid(?PayerKind $par = null): int
    {
        return (int) $this->allocations
            ->filter(fn (PaymentAllocation $part): bool => $part->payment->cancelled_at === null && ($par === null || $part->payment->payer_kind === $par))
            ->sum('amount_cents');
    }

    public function remaining(): int
    {
        return $this->cancelled_at === null ? $this->total() - $this->paid() : 0;
    }

    public function isLate(CarbonImmutable $today): bool
    {
        return $this->remaining() > 0 && $this->due_date->lt($today);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'kind' => InvoiceKind::class,
            'period_start' => 'immutable_date',
            'period_end' => 'immutable_date',
            'issue_date' => 'immutable_date',
            'due_date' => 'immutable_date',
            'cancelled_at' => 'immutable_datetime',
            'print_data' => 'array',
        ];
    }
}
