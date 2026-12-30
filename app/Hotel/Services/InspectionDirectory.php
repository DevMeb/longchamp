<?php

namespace App\Hotel\Services;

use App\Documents\Models\Document;
use App\Hotel\Enums\InspectionElement;
use App\Hotel\Enums\StayStatus;
use App\Hotel\Models\Contract;
use App\Hotel\Models\Inspection;
use App\Hotel\Models\InspectionItem;
use App\Hotel\Models\Stay;
use App\Hotel\Models\StayRoom;

/** États des lieux tels que les écrans les montrent. */
class InspectionDirectory
{
    /**
     * État des lieux d'un locataire : où en est celui de sa chambre, et tous ceux déjà terminés.
     *
     * @return array{etape: 'a_faire'|'en_cours'|'papier'|'fait'|null, id: int|null, rappeler: bool, liste: list<array{id: int, date: string, mode: string|null, remplace: bool, pages: list<int>}>}
     */
    public function forStay(Stay $stay): array
    {
        $occupations = $stay->occupations()->with('inspections.pages')->orderBy('from_date')->orderBy('id')->get();
        $actuelle = $stay->status === StayStatus::Active ? $occupations->last(fn (StayRoom $ligne): bool => $ligne->to_date === null) : null;
        $inspection = $actuelle?->inspections->first(fn (Inspection $i): bool => $i->cancelled_at === null);
        $etape = match (true) {
            $actuelle === null => null,
            $inspection === null => 'a_faire',
            default => $this->stage($inspection),
        };

        return [
            'etape' => $etape,
            'id' => $inspection?->id,
            // Ni « Déjà là », ni avant l'arrivée, ni après un changement de chambre
            'rappeler' => $actuelle !== null && $etape !== 'fait' && ! $stay->isResumed()
                && $actuelle->is($occupations->first()) && $actuelle->from_date->lte(HotelCalendar::today()),
            'liste' => array_values($occupations->flatMap(fn (StayRoom $ligne) => $ligne->inspections)
                ->filter(fn (Inspection $i): bool => $i->print_data !== null)->sortByDesc('id')
                ->map(fn (Inspection $i): array => [
                    'id' => $i->id,
                    'date' => $i->closed_at === null ? '' : FrenchDates::full($i->closed_at->setTimezone(config('site.timezone'))),
                    'mode' => $i->mode?->value,
                    'remplace' => $i->cancelled_at !== null,
                    'pages' => array_values($i->pages->map(fn (Document $page): int => $page->id)->all()),
                ])->all()),
        ];
    }

    /** @return array<string, mixed> Écran d'un état des lieux */
    public function page(Inspection $inspection): array
    {
        // Toujours relu : l'écran le recharge avant de faire signer
        $inspection = Inspection::with(['occupation.room', 'occupation.stay.person', 'items.photos', 'pages'])->findOrFail($inspection->id);
        $stay = $inspection->occupation->stay;

        return [
            'id' => $inspection->id,
            'sejour' => $stay->id,
            'prenom' => $stay->person->first_name,
            'nom' => $stay->person->shortName(),
            'chambre' => $inspection->occupation->room->number,
            'cles' => $inspection->keys_count,
            'badges' => $inspection->badges_count,
            'etape' => $this->stage($inspection),
            'remplace' => $inspection->cancelled_at !== null,
            'mode' => $inspection->mode?->value,
            'motif' => $inspection->refusal_reason,
            'pages' => $inspection->pages->map(fn (Document $page): int => $page->id)->all(),
            // Signé avec le contrat : c'est lui qu'on imprime ou photographie
            'contrat' => Contract::where('inspection_id', $inspection->id)->orderByDesc('id')->value('id'),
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
