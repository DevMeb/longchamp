<?php

namespace App\Hotel\Actions;

use App\Activity\Actions\LogActivity;
use App\Documents\Models\Document;
use App\Hotel\Enums\InvoiceKind;
use App\Hotel\Enums\PayerKind;
use App\Hotel\Enums\StayStatus;
use App\Hotel\HotelRuleException;
use App\Hotel\Models\Invoice;
use App\Hotel\Models\Payment;
use App\Hotel\Models\Refund;
use App\Hotel\Models\Stay;
use App\Hotel\Services\HotelCalendar;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * « Je me suis trompé » juste après « Faire entrer » : tout ce que l'entrée a créé est annulé, la chambre est
 * libre, et la personne n'apparaît ni dans « Partis » ni dans l'historique de la chambre. Les numéros déjà pris
 * restent, sur des pièces annulées. Possible tant que rien d'autre n'a été enregistré pour ce locataire.
 */
class CancelCheckIn
{
    /** Au-delà, ce n'est plus une erreur de saisie mais un vrai séjour. */
    public const int JOURS = 7;

    public const string MOTIF = 'Entrée faite par erreur';

    public function __construct(
        private readonly CancelInvoice $cancelInvoice,
        private readonly LogActivity $logActivity,
    ) {}

    public static function isPossible(Stay $stay): bool
    {
        if ($stay->status !== StayStatus::Active || $stay->created_at?->lt(now()->subDays(self::JOURS))) {
            return false;
        }
        $payments = $stay->payments()->valid()->get();
        // Arrivée : le premier loyer. Reprise : l'avance éventuelle, jamais un vrai paiement
        $dEntree = $stay->isResumed()
            ? $payments->every(fn (Payment $payment): bool => $payment->payer_kind === PayerKind::OpeningAdvance)
            : $payments->count() <= 1 && $payments->every(fn (Payment $payment): bool => $payment->payer_kind === PayerKind::Tenant);

        return $dEntree
            && $stay->deposit?->settlement === null
            && $stay->rents()->count() === 1
            && $stay->occupations()->count() === 1
            && $stay->cafStatuses()->count() === 1
            && $stay->invoices()->valid()->where('kind', InvoiceKind::Rent)->count() <= 1
            && Refund::where('stay_id', $stay->id)->whereNull('cancelled_at')->doesntExist();
    }

    public function handle(Stay $stay): void
    {
        DB::transaction(function () use ($stay): void {
            $stay = Stay::query()->lockForUpdate()->findOrFail($stay->id);
            if (! self::isPossible($stay)) {
                throw new HotelRuleException('Trop tard pour annuler cette entrée (plus de 7 jours, ou d’autres choses enregistrées) : utilisez « Faire sortir ».');
            }

            $annule = ['payments_cents' => (int) $stay->payments()->valid()->sum('amount_cents'), 'deposit_cents' => (int) $stay->deposit?->amount_cents];
            $stay->payments()->valid()->update(['cancelled_at' => now()]);
            $stay->invoices()->valid()->get()->each(fn (Invoice $invoice) => $this->cancelInvoice->handle($invoice, self::MOTIF));
            $stay->deposit?->update(['cancelled_at' => now()]);
            // Occupation de zéro jour, jamais dans le futur : la chambre peut être relouée tout de suite
            $occupation = $stay->occupations()->sole();
            $jour = $occupation->from_date->min(HotelCalendar::today());
            $occupation->update(['from_date' => $jour, 'to_date' => $jour]);
            foreach ($occupation->inspections()->valid()->get() as $inspection) {
                $inspection->update(['cancelled_at' => now()]);
                $this->logActivity->handle('hotel.etat_lieux.annule', $inspection);
            }
            $stay->update(['status' => StayStatus::Cancelled, 'planned_end_date' => null, 'end_date' => $jour]);

            // Sans autre séjour, la photo de la pièce d'identité n'a plus de raison d'être gardée
            if ($stay->person->stays()->whereNot('status', StayStatus::Cancelled)->doesntExist()) {
                $photos = Document::where(['type' => 'identite', 'documentable_type' => $stay->person->getMorphClass(), 'documentable_id' => $stay->person_id])->get();
                $chemins = $photos->pluck('path')->all();
                $photos->each->delete();
                if ($chemins !== []) {
                    $this->logActivity->handle('hotel.identite.effacee', $stay->person);
                }
                DB::afterCommit(fn () => Storage::disk('local')->delete($chemins));
            }
            $this->logActivity->handle('hotel.sejour.entree_annulee', $stay, after: ['room_id' => $occupation->room_id, ...$annule]);
        });
    }
}
