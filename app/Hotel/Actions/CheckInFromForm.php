<?php

namespace App\Hotel\Actions;

use App\Hotel\Enums\CafStatus;
use App\Hotel\Enums\PaymentMethod;
use App\Hotel\Enums\StayStatus;
use App\Hotel\HotelRuleException;
use App\Hotel\Http\Requests\CheckInRequest;
use App\Hotel\Models\Person;
use App\Hotel\Models\Room;
use App\Hotel\Models\Stay;
use App\Hotel\Services\HotelCalendar;
use Illuminate\Support\Facades\DB;

/** Enregistre le formulaire « Faire entrer » ou « Réserver » d'un bloc : fiche de la personne, photo, séjour. */
class CheckInFromForm
{
    public function __construct(
        private readonly CheckIn $checkIn,
        private readonly ResumeStay $resumeStay,
        private readonly ReserveStay $reserveStay,
        private readonly StoreIdentityPhoto $storeIdentityPhoto,
    ) {}

    public function handle(CheckInRequest $form): Stay
    {
        $cle = (string) $form->validated('cle');
        $dejaLa = Stay::firstWhere('submission_key', $cle);
        if ($dejaLa?->status === StayStatus::Cancelled) {
            throw new HotelRuleException('Ce formulaire a déjà servi. Rouvrez-le et recommencez.');
        }
        if ($dejaLa !== null) {
            return $dejaLa;
        }

        return DB::transaction(function () use ($form, $cle): Stay {
            $telephone = $form->validated('telephone');
            $person = $form->validated('personne_id') === null
                ? Person::create(['first_name' => trim((string) $form->validated('prenom')), 'last_name' => trim((string) $form->validated('nom'))])
                : Person::findOrFail($form->validated('personne_id'));
            if (filled($telephone)) {
                $person->update(['phone' => $telephone]);
            }

            $room = Room::where('number', $form->validated('chambre'))->sole();
            $caf = CafStatus::from((string) $form->validated('caf'));
            $date = $form->day('date') ?? HotelCalendar::today();
            $personnes = (int) $form->validated('personnes');
            $loyer = $form->cents('loyer');

            $stay = match (true) {
                $form->isReservation() => $this->reserveStay->handle($room, $person, $personnes, $loyer, $date, $caf, $form->cents('caution')),
                $form->boolean('deja_la') => $this->resumeStay->handle($room, $person, $personnes, $loyer, $date, (int) $form->validated('jour'), $caf, $this->openingBalance($form), $form->cents('caution'), filled($form->validated('caf_habituel')) ? $form->cents('caf_habituel') : null, filled($form->validated('solde_caf')) ? $form->cents('solde_caf') : 0),
                default => $this->checkIn->handle($room, $person, $personnes, $loyer, $date, $caf, $form->cents('caution'), $loyer, PaymentMethod::from((string) $form->validated('comment'))),
            };

            $stay->update(['submission_key' => $cle]);

            $photo = $form->file('identite');
            if ($photo !== null) {
                $this->storeIdentityPhoto->handle($person, (string) $photo->get());
            }

            return $stay;
        });
    }

    /** Positif : doit déjà. Négatif : a payé d'avance. */
    private function openingBalance(CheckInRequest $form): int
    {
        return match ($form->validated('solde')) {
            'doit' => $form->cents('solde_montant'),
            'avance' => -$form->cents('solde_montant'),
            default => 0,
        };
    }
}
