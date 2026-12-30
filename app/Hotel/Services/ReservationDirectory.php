<?php

namespace App\Hotel\Services;

use App\Documents\Models\Document;
use App\Hotel\Actions\EnterReservedStay;
use App\Hotel\Enums\StayStatus;
use App\Hotel\Models\Stay;
use Illuminate\Database\Eloquent\Collection;

/** Données de l'écran d'une réservation, et des listes où elle apparaît. */
class ReservationDirectory
{
    public function __construct(private readonly TenantDirectory $tenants) {}

    /** @return Collection<int, Stay> Prochaines arrivées d'abord */
    public function upcoming(): Collection
    {
        return Stay::query()->where('status', StayStatus::Planned)
            ->with(['person', 'currentOccupation.room.zone', ...Standing::RELATIONS])->orderBy('start_date')->orderBy('id')->get();
    }

    /** @return array<string, mixed> */
    public function page(Stay $stay): array
    {
        $stay->load(['person', 'deposit', 'guardian', 'recipients', 'occupations.room.zone', ...Standing::RELATIONS]);
        $facture = EnterReservedStay::firstInvoice($stay);
        $chambre = $stay->occupations->first()?->room;

        return [
            'sejour' => $stay->id,
            'nom' => $stay->person->fullName(),
            'prenom' => $stay->person->first_name,
            'telephone' => $stay->person->phone,
            'chambre' => $chambre?->number,
            'zone' => $chambre?->zone->name,
            'arrivee' => FrenchDates::full($stay->start_date),
            'loyer' => $facture === null ? null : ['facture' => $facture->id, 'numero' => $facture->number, 'cents' => $facture->total(), 'reste_cents' => $facture->remaining()],
            'depot' => $stay->deposit === null ? null : $this->tenants->depositRow($stay->deposit->setRelation('stay', $stay)),
            'contrat_valide' => ContractText::isValidated(),
            'tuteur' => $stay->guardian?->name,
            'identite' => Document::where(['type' => 'identite', 'documentable_type' => $stay->person->getMorphClass(), 'documentable_id' => $stay->person_id])->exists(),
            'manque' => EnterReservedStay::missing($stay),
            // À rendre si la réservation est annulée
            'loyer_recu_cents' => (int) $stay->payments->whereNull('cancelled_at')->sum('amount_cents') - (int) $stay->payments->sum(fn ($payment): int => (int) $payment->refunds->whereNull('cancelled_at')->sum('amount_cents')),
        ];
    }
}
