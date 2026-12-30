<?php

namespace App\Hotel\Models;

use App\Documents\FileTitle;
use App\Documents\Models\Document;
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
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Contrat signé, avec ses annexes (règlement intérieur, état des lieux). N'existe qu'une fois signé, ou imprimé pour
 * l'être ; il ne change plus : une erreur se corrige en le refaisant.
 *
 * @property InspectionMode $mode
 * @property array<string, mixed> $print_data
 * @property CarbonImmutable|null $completed_at
 * @property CarbonImmutable|null $cancelled_at
 */
#[Table('hotel_contracts')]
#[UsePolicy(HotelPolicy::class)]
#[Fillable(['number', 'stay_id', 'inspection_id', 'mode', 'signature_path', 'signature_sha256', 'print_data', 'completed_at', 'cancelled_at'])]
class Contract extends Model
{
    /** Type du PDF archivé */
    public const string PDF = 'contrat';

    /** Type des photos de la feuille signée */
    public const string PAGE = 'contrat_papier';

    /** @return BelongsTo<Stay, $this> */
    public function stay(): BelongsTo
    {
        return $this->belongsTo(Stay::class);
    }

    /** @return BelongsTo<Inspection, $this> */
    public function inspection(): BelongsTo
    {
        return $this->belongsTo(Inspection::class);
    }

    /** @return MorphMany<Document, $this> */
    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable')->where('type', self::PDF);
    }

    /** @return MorphMany<Document, $this> Pages signées sur papier, en photo */
    public function pages(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable')->where('type', self::PAGE)->orderBy('id');
    }

    /** @param  Builder<$this>  $query */
    #[Scope]
    protected function valid(Builder $query): void
    {
        $query->whereNull('cancelled_at');
    }

    /** « CONTRAT MARTIN C-2027-0001 » */
    public function fileTitle(): string
    {
        return FileTitle::from("contrat {$this->stay->person->last_name} {$this->number}");
    }

    /** Signature archivée, vérifiée : absente ou modifiée, c'est une erreur. */
    public function signature(): ?string
    {
        if ($this->signature_path === null) {
            return null;
        }
        $contenu = Storage::disk('local')->get($this->signature_path);
        if ($contenu === null || ! hash_equals((string) $this->signature_sha256, hash('sha256', $contenu))) {
            throw new RuntimeException("Signature du contrat {$this->number} absente ou modifiée.");
        }

        return $contenu;
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['mode' => InspectionMode::class, 'print_data' => 'array', 'completed_at' => 'immutable_datetime', 'cancelled_at' => 'immutable_datetime'];
    }
}
