<?php

namespace App\Hotel\Http\Controllers;

use App\Hotel\Actions\ChangeOpeningCaf;
use App\Hotel\Actions\ChangeRent;
use App\Hotel\Actions\ChangeRoom;
use App\Hotel\Actions\UpdateCaf;
use App\Hotel\Enums\CafStatus;
use App\Hotel\Enums\StayStatus;
use App\Hotel\Http\Requests\ChangeStayRequest;
use App\Hotel\Models\Room;
use App\Hotel\Models\Stay;
use App\Hotel\Services\FrenchDates;
use App\Hotel\Services\HotelCalendar;
use App\Hotel\Services\RoomDirectory;
use App\Hotel\Services\Standing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** Section « Modifier » de la fiche : loyer, chambre, situation CAF. Un locataire parti ne se modifie plus. */
class ChangeStayController
{
    public function __construct(
        private readonly ChangeRent $changeRent,
        private readonly RoomDirectory $rooms,
    ) {}

    public function edit(Stay $stay, string $quoi): Response
    {
        Gate::authorize('update', $stay);
        abort_unless($stay->status === StayStatus::Active, 404);
        $today = HotelCalendar::today();
        $stay->load('person', 'currentOccupation.room.zone', ...Standing::RELATIONS);
        $prochaine = $this->changeRent->effectiveDate($stay);
        $loyer = $stay->rentOn($today) ?? $stay->rents->first();
        $dette = ChangeOpeningCaf::openingInvoice($stay);

        return Inertia::render(['loyer' => 'Hotel/ChangerLoyer', 'chambre' => 'Hotel/ChangerChambre', 'caf' => 'Hotel/SituationCaf'][$quoi], [
            'sejour' => $stay->id,
            'nom' => $stay->person->shortName(),
            'prenom' => $stay->person->first_name,
            'aujourdhui' => $today->toDateString(),
            'prochaine' => ['date' => $prochaine->toDateString(), 'texte' => FrenchDates::day($prochaine)],
            'jour' => $stay->billing_day,
            'loyer_cents' => $loyer?->amount_cents,
            'personnes' => $loyer->occupants ?? 1,
            'caf' => $stay->cafStatusOn($today)->value,
            'caf_habituel_cents' => $stay->usualCafAmount(),
            'dette' => $dette === null ? null : ['total_cents' => $dette->total(), 'caf_cents' => (int) $stay->opening_caf_due_cents],
            'chambre' => $stay->currentOccupation === null ? null : $this->rooms->describe($stay->currentOccupation->room),
            'libres' => $quoi === 'chambre' ? $this->rooms->free() : [],
        ]);
    }

    public function rent(ChangeStayRequest $request, Stay $stay): RedirectResponse
    {
        $debut = $this->changeRent->handle($stay, $request->cents('loyer'), (int) $request->validated('personnes'), $request->day('date'));

        return $this->back($stay, 'Nouveau loyer à partir du '.FrenchDates::full($debut).'.');
    }

    public function room(ChangeStayRequest $request, Stay $stay, ChangeRoom $changeRoom): RedirectResponse
    {
        $room = Room::where('number', $request->validated('chambre'))->sole();
        $debut = $changeRoom->handle($stay, $room, $request->cents('loyer'), $request->day('date'));

        return $this->back($stay, "Maintenant dans la chambre {$room->number}. Nouveau loyer à partir du ".FrenchDates::full($debut).'.');
    }

    public function caf(ChangeStayRequest $request, Stay $stay, UpdateCaf $updateCaf): RedirectResponse
    {
        $situation = CafStatus::from((string) $request->validated('caf'));
        $debut = $request->day('date') ?? $this->changeRent->effectiveDate($stay);
        $montant = fn (string $champ): ?int => filled($request->validated($champ)) ? $request->cents($champ) : null;
        ['change' => $change, 'factures' => $factures] = $updateCaf->handle($stay, $situation, $debut, $montant('montant'), $montant('solde_caf'));

        return $this->back($stay, ($change ? 'Situation CAF enregistrée, à partir du '.FrenchDates::full($debut).'.' : 'C’est noté.').$this->reissued($factures));
    }

    /**
     * L'application ne sait pas si une facture a été envoyée : elle le rappelle.
     *
     * @param  list<string>  $factures
     */
    private function reissued(array $factures): string
    {
        return match (count($factures)) {
            0 => '',
            1 => " Facture {$factures[0]} mise à jour : si vous l’avez déjà envoyée, renvoyez-la.",
            default => ' Factures '.Arr::join($factures, ', ', ' et ').' mises à jour : si vous les avez déjà envoyées, renvoyez-les.',
        };
    }

    private function back(Stay $stay, string $message): RedirectResponse
    {
        return redirect()->route('hotel.locataires.show', $stay)->with('success', $message);
    }
}
