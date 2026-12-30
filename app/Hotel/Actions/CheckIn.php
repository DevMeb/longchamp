<?php

namespace App\Hotel\Actions;

use App\Activity\Actions\LogActivity;
use App\Hotel\Enums\CafStatus;
use App\Hotel\Enums\PayerKind;
use App\Hotel\Enums\PaymentMethod;
use App\Hotel\HotelRuleException;
use App\Hotel\Models\Deposit;
use App\Hotel\Models\Person;
use App\Hotel\Models\Room;
use App\Hotel\Models\Stay;
use App\Hotel\Services\HotelCalendar;
use App\Hotel\Services\HotelDocuments;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * « Elle a payé : faire entrer ». Règle d'or : personne n'entre sans avoir payé le premier loyer ET une
 * caution. Tout est enregistré ensemble, ou rien : séjour, première facture, caution et sa demande de dépôt de
 * garantie (déjà soldée), paiement, reçu.
 */
class CheckIn
{
    /** Au-delà, c'est une erreur de date, ou un locataire déjà là (ResumeStay). */
    public const int JOURS_AVANT_OU_APRES = 31;

    public function __construct(
        private readonly OpenStay $openStay,
        private readonly CreateDueInvoices $createDueInvoices,
        private readonly RecordPayment $recordPayment,
        private readonly IssueDepositRequest $issueDepositRequest,
        private readonly LogActivity $logActivity,
        private readonly HotelDocuments $documents,
    ) {}

    public function handle(
        Room $room,
        Person $person,
        int $occupants,
        int $rentCents,
        CarbonImmutable $startDate,
        CafStatus $caf,
        int $depositCents,
        int $paidCents,
        PaymentMethod $method,
    ): Stay {
        $today = HotelCalendar::today();
        if ($depositCents <= 0) {
            throw new HotelRuleException('Il faut une caution avant de faire entrer.');
        }
        if ($paidCents < $rentCents) {
            throw new HotelRuleException('Le premier loyer doit être payé en entier avant de faire entrer.');
        }
        if (abs($today->diffInDays($startDate)) > self::JOURS_AVANT_OU_APRES) {
            throw new HotelRuleException('Cette date d’arrivée est trop éloignée d’aujourd’hui.');
        }

        return DB::transaction(function () use ($room, $person, $occupants, $rentCents, $startDate, $caf, $depositCents, $paidCents, $method, $today): Stay {
            $stay = $this->openStay->handle($room, $person, $occupants, $rentCents, $startDate, $startDate->day, $startDate, $caf);

            // Toujours en espèces ; $method est celui du loyer (décision du 30/12/2026)
            $this->issueDepositRequest->handle(Deposit::create(['stay_id' => $stay->id, 'amount_cents' => $depositCents, 'method' => PaymentMethod::Cash, 'received_on' => $today]));
            $this->createDueInvoices->handle($stay);
            // Pas encore imprimée : sans contenu, le paiement ne fait pas une seconde version
            $stay->invoices()->update(['print_data' => null]);
            $this->recordPayment->handle($stay, PayerKind::Tenant, $paidCents, $method);
            // Facture et paiement naissent ensemble : le PDF, pas encore fabriqué, montre ce paiement
            foreach ($stay->invoices()->get() as $invoice) {
                $invoice->update(['print_data' => $this->documents->invoiceData($invoice, version: 1)]);
            }

            $this->logActivity->handle('hotel.sejour.entree', $stay, after: [
                'room_id' => $room->id, 'start_date' => $startDate->toDateString(), 'rent_cents' => $rentCents, 'deposit_cents' => $depositCents,
            ]);

            return $stay->refresh();
        });
    }
}
