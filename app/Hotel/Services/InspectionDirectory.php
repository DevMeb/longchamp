<?php

namespace App\Hotel\Services;

use App\Documents\Models\Document;
use App\Hotel\Enums\InspectionElement;
use App\Hotel\Models\Inspection;
use App\Hotel\Models\InspectionItem;

/** États des lieux tels que les écrans les montrent. */
class InspectionDirectory
{
    /** @return array<string, mixed> Écran d'un état des lieux */
    public function page(Inspection $inspection): array
    {
        // Toujours relu : l'écran le recharge avant de faire signer
        $inspection = Inspection::with(['occupation.room', 'occupation.stay.person', 'items.photos'])->findOrFail($inspection->id);
        $stay = $inspection->occupation->stay;

        return [
            'id' => $inspection->id,
            'sejour' => $stay->id,
            'prenom' => $stay->person->first_name,
            'nom' => $stay->person->shortName(),
            'chambre' => $inspection->occupation->room->number,
            'cles' => $inspection->keys_count,
            'etape' => $this->stage($inspection),
            'remplace' => $inspection->cancelled_at !== null,
            'empreinte' => $inspection->fingerprint(),
            'elements' => $inspection->items->map(fn (InspectionItem $item): array => [
                'id' => $item->id,
                'titre' => $item->label,
                'autre' => $item->element === InspectionElement::Other,
                'etat' => $item->state->value,
                'remarque' => $item->note ?? '',
                'photos' => $item->photos->map(fn (Document $photo): int => $photo->id)->all(),
            ])->all(),
        ];
    }

    /** @return 'en_cours'|'papier'|'fait' */
    private function stage(Inspection $inspection): string
    {
        return match (true) {
            $inspection->isDone() => 'fait',
            $inspection->isClosed() => 'papier',
            default => 'en_cours',
        };
    }
}
