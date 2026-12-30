<?php

namespace App\Hotel\Models;

use App\Documents\FileTitle;
use App\Documents\Models\Document;
use App\Hotel\Enums\CafStatus;
use App\Hotel\Enums\StayKind;
use App\Hotel\Enums\StayStatus;
use App\Hotel\Policies\HotelPolicy;
use App\Hotel\Services\CafSchedule;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\Hotel\StayFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * @property StayKind $kind
 * @property StayStatus $status
 * @property CarbonImmutable $start_date
 * @property CarbonImmutable $billing_starts_on
 * @property CarbonImmutable|null $planned_end_date
 * @property CarbonImmutable|null $end_date
 * @property CarbonImmutable|null $usual_caf_set_at
 */
#[Table('hotel_stays')]
#[UsePolicy(HotelPolicy::class)]
#[Fillable(['person_id', 'kind', 'status', 'start_date', 'billing_day', 'billing_starts_on', 'planned_end_date', 'end_date', 'opening_balance_cents', 'opening_caf_cents', 'opening_caf_due_cents', 'usual_caf_cents', 'usual_caf_set_at', 'guardian_organization_id', 'submission_key'])]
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

    /** @return HasOne<StayRoom, $this> */
    public function currentOccupation(): HasOne
    {
        return $this->hasOne(StayRoom::class)->whereNull('to_date');
    }

    /** @return HasMany<StayCafStatus, $this> */
    public function cafStatuses(): HasMany
    {
        return $this->hasMany(StayCafStatus::class)->orderBy('effective_from');
    }

    /** @return HasMany<Invoice, $this> */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class)->orderBy('due_date')->orderBy('id');
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderBy('received_on')->orderBy('id');
    }

    /** @return BelongsTo<Organization, $this> */
    public function guardian(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'guardian_organization_id');
    }

    /** @return BelongsToMany<Contact, $this> « Envoyé à » : personnes qui reçoivent les factures */
    public function recipients(): BelongsToMany
    {
        return $this->belongsToMany(Contact::class, 'hotel_stay_recipients')->withTimestamps();
    }

    /**
     * Tuteur à qui envoyer un document, qui reste au nom du locataire.
     *
     * @return array{nom: string, adresses: list<string>, sejour: int}|null
     */
    public function guardianToSend(): ?array
    {
        return $this->guardian === null ? null
            : ['nom' => $this->guardian->name, 'adresses' => array_values($this->recipients->pluck('email')->filter()->all()), 'sejour' => $this->id];
    }

    /** @return HasMany<Contract, $this> */
    public function contracts(): HasMany
    {
        return $this->hasMany(Contract::class)->orderBy('id');
    }

    /** @return MorphMany<Document, $this> Attestations de résidence, une version par attestation faite */
    public function certificates(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable')->where('type', 'attestation')->orderBy('version');
    }

    /** « ATTESTATION DE RESIDENCE MARTIN 30 DECEMBRE 2026 » */
    public function certificateTitle(Document $certificate): string
    {
        $jour = CarbonImmutable::parse($certificate->generated_at)->setTimezone(config('site.timezone'))->locale('fr')->isoFormat('D MMMM YYYY');

        return FileTitle::from("attestation de résidence {$this->person->last_name} {$jour}");
    }

    /** @return HasOne<Deposit, $this> */
    public function deposit(): HasOne
    {
        return $this->hasOne(Deposit::class)->whereNull('cancelled_at');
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

    public function cafStatusOn(CarbonInterface $date): CafStatus
    {
        return $this->cafStatuses
            ->last(fn (StayCafStatus $ligne): bool => $ligne->effective_from->toDateString() <= $date->toDateString())
            ->status ?? CafStatus::None;
    }

    /** Déjà là avant l'application : facturé à partir de sa prochaine échéance, et non de son arrivée. */
    public function isResumed(): bool
    {
        return ! $this->billing_starts_on->equalTo($this->start_date);
    }

    /** Ce qui reste dû : factures non annulées, y compris celles dont l'échéance arrive. */
    public function balance(): int
    {
        return (int) $this->invoices->sum(fn (Invoice $invoice): int => $invoice->remaining());
    }

    /** Argent en trop, gardé ou en attente d'un choix du patron. */
    public function credit(): int
    {
        return (int) $this->payments->sum(fn (Payment $payment): int => $payment->surplus());
    }

    /** Argent en trop sur lequel le patron doit encore choisir : garder pour la suite ou rendre. */
    public function undecidedCredit(): int
    {
        return (int) $this->payments->sum(fn (Payment $payment): int => $payment->undecided());
    }

    /** Montant « d'habitude » de la CAF pour un mois. Null si inconnu. */
    public function usualCafAmount(): ?int
    {
        return CafSchedule::of($this)->usual;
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
            'usual_caf_set_at' => 'immutable_datetime',
        ];
    }
}
