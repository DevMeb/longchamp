<?php

namespace App\Hotel\Services;

use App\Documents\Models\Document;
use App\Hotel\Enums\InspectionDirection;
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
    /** Après un départ ou un changement de chambre, on rappelle l'état des lieux de sortie pendant une semaine. */
    private const int RAPPEL = 7;

    public function __construct(private readonly ExitDifferences $differences) {}

    /**
     * État des lieux d'un locataire : où en est celui de sa chambre, et tous ceux déjà terminés.
     *
     * @return array{etape: 'a_faire'|'en_cours'|'papier'|'fait'|null, id: int|null, rappeler: bool, liste: list<array{id: int, sortie: bool, date: string, mode: string|null, remplace: bool, pages: list<int>}>}
     */
    public function forStay(Stay $stay): array
    {
        $occupations = $stay->occupations()->with('inspections.pages')->orderBy('from_date')->orderBy('id')->get();
        $actuelle = $stay->status === StayStatus::Active ? $occupations->last(fn (StayRoom $ligne): bool => $ligne->to_date === null) : null;
        $inspection = $actuelle?->inspections->first(fn (Inspection $i): bool => $i->cancelled_at === null && $i->direction === InspectionDirection::Entry);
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
                    'sortie' => $i->direction === InspectionDirection::Exit,
                    'date' => $i->closed_at === null ? '' : FrenchDates::full($i->closed_at->setTimezone(config('site.timezone'))),
                    'mode' => $i->mode?->value,
                    'remplace' => $i->cancelled_at !== null,
                    'pages' => array_values($i->pages->map(fn (Document $page): int => $page->id)->all()),
                ])->all()),
        ];
    }

    /**
     * État des lieux de sortie de la chambre qu'il quitte (sa chambre actuelle, ou la dernière).
     *
     * @return array{etape: 'a_faire'|'en_cours'|'papier'|'fait', id: int|null, avec_entree: bool, a_facturer: int}|null
     */
    public function exitOf(Stay $stay): ?array
    {
        $occupation = $stay->occupations()->with('inspections.items')->orderByDesc('from_date')->orderByDesc('id')->first();
        if ($occupation === null || ! in_array($stay->status, [StayStatus::Active, StayStatus::Ended], true)) {
            return null;
        }
        $sortie = $this->valid($occupation, InspectionDirection::Exit);

        return [
            'etape' => $sortie === null ? 'a_faire' : $this->stage($sortie),
            'id' => $sortie?->id,
            'avec_entree' => $this->valid($occupation, InspectionDirection::Entry)?->isClosed() === true,
            'a_facturer' => $sortie?->isClosed() === true ? count(array_filter($this->differences->of($sortie), fn (array $ecart): bool => $ecart['facturer'])) : 0,
        ];
    }

    /**
     * Chambres quittées depuis peu, avec un état des lieux d'entrée, dont la sortie n'est pas terminée.
     *
     * @return list<array{occupation: StayRoom, papier: bool}>
     */
    public function exitsToDo(Stay $stay): array
    {
        $depuis = HotelCalendar::today()->subDays(self::RAPPEL);

        return array_values($stay->occupations()->with('inspections', 'room')->whereNotNull('to_date')->whereDate('to_date', '>=', $depuis)->get()
            ->filter(fn (StayRoom $ligne): bool => $this->valid($ligne, InspectionDirection::Entry)?->isClosed() === true && $this->valid($ligne, InspectionDirection::Exit)?->isDone() !== true)
            ->map(fn (StayRoom $ligne): array => ['occupation' => $ligne, 'papier' => $this->valid($ligne, InspectionDirection::Exit)?->isClosed() === true])->all());
    }

    private function valid(StayRoom $occupation, InspectionDirection $direction): ?Inspection
    {
        return $occupation->inspections->first(fn (Inspection $i): bool => $i->cancelled_at === null && $i->direction === $direction);
    }

    /** @return array<string, mixed> Écran d'un état des lieux */
    public function page(Inspection $inspection): array
    {
        // Toujours relu : l'écran le recharge avant de faire signer
        $inspection = Inspection::with(['occupation.room', 'occupation.stay.person', 'items.photos', 'pages'])->findOrFail($inspection->id);
        $stay = $inspection->occupation->stay;
        $sortie = $inspection->direction === InspectionDirection::Exit;
        $entree = $inspection->entry();
        $avant = $entree === null ? [] : $entree->items->keyBy(fn (InspectionItem $item): string => $item->element->value)->all();

        return [
            'id' => $inspection->id,
            'sortie' => $sortie,
            // Sortie : ce qui a été remis à l'entrée, et le PDF à relire
            'entree' => $entree === null ? null : ['id' => $entree->id, 'cles' => $entree->keys_count, 'badges' => $entree->badges_count],
            'ecarts' => $sortie ? $this->differences->of($inspection) : [],
            'present' => $stay->status === StayStatus::Active,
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
                'avant' => isset($avant[$item->element->value]) ? $avant[$item->element->value]->state->label().(filled($avant[$item->element->value]->note) ? ' · '.$avant[$item->element->value]->note : '') : null,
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
