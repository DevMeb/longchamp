<?php

namespace App\Hotel\Models;

use App\Documents\Models\Document;
use App\Hotel\Enums\InspectionDirection;
use App\Hotel\Enums\InspectionMode;
use App\Hotel\Enums\StayStatus;
use App\Hotel\HotelRuleException;
use App\Hotel\Policies\HotelPolicy;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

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
#[Fillable(['stay_room_id', 'direction', 'keys_count', 'badges_count', 'mode', 'refusal_reason', 'signature_path', 'signature_sha256', 'print_data', 'closed_at', 'completed_at', 'cancelled_at'])]
class Inspection extends Model
{
    /** Clés et badges remis d'habitude : une clé, un badge (décision du 30/12/2026) */
    public const int REMIS = 1;

    /** Type du PDF archivé */
    public const string PDF = 'etat_des_lieux';

    /** Type des photos de la feuille signée */
    public const string PAGE = 'etat_des_lieux_papier';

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

    /** @return MorphMany<Document, $this> PDF archivé */
    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable')->where('type', self::PDF);
    }

    /** @return MorphMany<Document, $this> Pages signées sur papier, en photo */
    public function pages(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable')->where('type', self::PAGE)->orderBy('id');
    }

    /** @return Builder<Document> Photos de tous ses éléments */
    public function photos(): Builder
    {
        return Document::query()->where('type', InspectionItem::PHOTO)
            ->where('documentable_type', (new InspectionItem)->getMorphClass())
            ->whereIn('documentable_id', $this->items()->reorder()->select('id'));
    }

    /** Pour une sortie : l'état des lieux d'entrée de la même chambre, s'il a été terminé. */
    public function entry(): ?self
    {
        return $this->direction === InspectionDirection::Entry ? null
            : self::query()->whereNull('cancelled_at')->where('stay_room_id', $this->stay_room_id)->where('direction', InspectionDirection::Entry)->whereNotNull('closed_at')->with('items')->first();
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

    /**
     * Ouvre une transaction, verrouille le séjour, puis donne l'état des lieux relu. Le séjour se cherche AVANT la
     * transaction : sous MySQL, sa première lecture fige ce qu'elle voit ; faite avant l'attente du verrou, elle
     * montrerait un état des lieux périmé (tests/Manual/etat-des-lieux-simultane.php).
     *
     * @template T
     *
     * @param  Closure(self): T  $action
     * @return T
     */
    public function locked(Closure $action): mixed
    {
        $sejour = $this->occupation()->value('stay_id');

        return DB::transaction(function () use ($sejour, $action): mixed {
            Stay::query()->lockForUpdate()->findOrFail($sejour);

            return $action(self::with('occupation.stay')->findOrFail($this->id));
        });
    }

    /**
     * Pareil, et refuse s'il ne se modifie plus.
     *
     * @template T
     *
     * @param  Closure(self): T  $action
     * @return T
     */
    public function edited(Closure $action): mixed
    {
        return $this->locked(function (self $inspection) use ($action): mixed {
            $inspection->assertEditable();

            return $action($inspection);
        });
    }

    public function assertEditable(): void
    {
        if ($this->isClosed() || $this->cancelled_at !== null) {
            throw new HotelRuleException('Cet état des lieux est terminé.');
        }
        $this->assertStillThere();
    }

    /** Le locataire est toujours dans la chambre concernée. Un état des lieux de sortie peut se faire après, chambre vide. */
    public function assertStillThere(): void
    {
        if ($this->direction === InspectionDirection::Exit && $this->occupation->stay->status !== StayStatus::Cancelled) {
            return;
        }
        if ($this->occupation->to_date !== null || $this->occupation->stay->status !== StayStatus::Active) {
            throw new HotelRuleException('Ce locataire n’est plus dans cette chambre : l’état des lieux ne se modifie plus.');
        }
    }

    /** Signature archivée, vérifiée : absente ou modifiée, c'est une erreur. */
    public function signature(): string
    {
        $contenu = Storage::disk('local')->get((string) $this->signature_path);
        if ($contenu === null || ! hash_equals((string) $this->signature_sha256, hash('sha256', $contenu))) {
            throw new RuntimeException("Signature de l’état des lieux {$this->id} absente ou modifiée.");
        }

        return $contenu;
    }

    /** Empreinte de ce que le locataire relit avant de signer : clés, badges, états, remarques et photos. */
    public function fingerprint(): string
    {
        return hash('sha256', (string) json_encode([
            $this->keys_count,
            $this->badges_count,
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
            'badges_count' => 'integer',
            'print_data' => 'array',
            'closed_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
        ];
    }
}
