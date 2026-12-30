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

/** Contrat tel qu'il se lit avant la signature, et données de ses écrans. */
class ContractDirectory
{
    public function __construct(private readonly ContractText $text) {}

    /** État des lieux d'entrée de sa chambre actuelle : l'annexe 2. */
    public function inspection(Stay $stay): ?Inspection
    {
        return $stay->currentOccupation?->inspections()->valid()->where('direction', InspectionDirection::Entry)->first();
    }

    /** Un nouvel arrivant signe avec son état des lieux ; pour un locataire déjà là, il est facultatif. */
    public function needsInspection(Stay $stay): bool
    {
        return ! $stay->isResumed();
    }

    /** Reste-t-il un contrat à signer ? Jamais tant que son texte n'est pas validé. */
    public function toSign(Stay $stay): bool
    {
        return ContractText::isValidated() && $stay->status === StayStatus::Active && $stay->contracts()->valid()->doesntExist();
    }

    /** @return array{version: string, locataire: string, chambre: string, articles: list<array{titre: string, textes: list<string>}>, reglement: list<array{titre: string, regles: list<string>}>, etat_des_lieux: array<string, mixed>|null} */
    public function content(Stay $stay): array
    {
        $stay->loadMissing('person', 'currentOccupation.room.zone', 'rents', 'deposit');
        $room = $stay->currentOccupation?->room;
        $inspection = $this->inspection($stay);

        return [
            'version' => (string) config('contrat.version'),
            'locataire' => $stay->person->fullName(),
            'chambre' => "Chambre {$room?->number} · {$room?->zone->name}",
            'articles' => $this->text->articles($stay, $inspection !== null || $this->needsInspection($stay)),
            'reglement' => $this->text->rules(),
            'etat_des_lieux' => $inspection === null ? null : $this->summary($inspection),
        ];
    }

    /** Empreinte de tout ce qui est lu avant de signer, photos comprises. */
    public function fingerprint(Stay $stay): string
    {
        return hash('sha256', (string) json_encode([$this->content($stay), $this->inspection($stay)?->fingerprint()]));
    }

    /** @return array<string, mixed> Écran du contrat */
    public function page(Stay $stay): array
    {
        $contrat = $stay->contracts()->valid()->with('pages')->first();
        $inspection = $this->inspection($stay);

        return [
            'sejour' => $stay->id,
            'nom' => $stay->person->shortName(),
            'prenom' => $stay->person->first_name,
            'valide' => ContractText::isValidated(),
            'contenu' => $contrat === null ? $this->content($stay) : null,
            'empreinte' => $contrat === null ? $this->fingerprint($stay) : null,
            'etat_des_lieux' => [
                'id' => $inspection?->id,
                'obligatoire' => $inspection === null && $this->needsInspection($stay),
                'termine' => $inspection?->isClosed() ?? false,
            ],
            'tuteur' => $stay->guardian?->name,
            'signe' => $contrat === null ? null : [...$this->row($contrat), 'pages' => $contrat->pages->map(fn (Document $page): int => $page->id)->all()],
        ];
    }

    /** @return array{id: int, numero: string, date: string, a_photographier: bool, remplace: bool} Ligne de « Ses documents » */
    public function row(Contract $contract): array
    {
        return [
            'id' => $contract->id,
            'numero' => $contract->number,
            'date' => $contract->created_at === null ? '' : FrenchDates::full($contract->created_at->toImmutable()->setTimezone(config('site.timezone'))),
            'a_photographier' => $contract->completed_at === null && $contract->cancelled_at === null,
            'remplace' => $contract->cancelled_at !== null,
        ];
    }

    /** @return array{cles: int|null, badges: int|null, elements: list<array{titre: string, etat: string, remarque: string|null}>, photos: int} */
    private function summary(Inspection $inspection): array
    {
        $elements = $inspection->items()->withCount('photos')->get()
            ->reject(fn (InspectionItem $item): bool => $item->element === InspectionElement::Other && blank($item->note) && (int) $item->getAttribute('photos_count') === 0);

        return [
            'cles' => $inspection->keys_count,
            'badges' => $inspection->badges_count,
            'elements' => array_values($elements->map(fn (InspectionItem $item): array => ['titre' => $item->label, 'etat' => $item->state->label(), 'remarque' => $item->note])->all()),
            'photos' => (int) $elements->sum(fn (InspectionItem $item): int => (int) $item->getAttribute('photos_count')),
        ];
    }
}
